<?php
declare(strict_types=1);

require_once __DIR__ . '/inventory.php';

/**
 * Best-effort behavior tracking. A pending migration must never break a buyer action.
 */
function recommendation_record_behavior(
    mysqli $conn,
    int $userId,
    int $productId,
    string $event
): void {
    if ($userId <= 0 || $productId <= 0 || !in_array($event, ['view', 'wishlist_add', 'wishlist_remove'], true)) {
        return;
    }

    // Saving and removing update recency. Only the wishlist table owns membership.
    $views = (int)($event === 'view');
    try {
        $stmt = $conn->prepare(
            'INSERT INTO user_listing_behavior (user_id, product_id, view_count)
             VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE view_count = view_count + ?, last_interacted_at = CURRENT_TIMESTAMP'
        );
        $stmt->bind_param('iiii', $userId, $productId, $views, $views);
        $stmt->execute();
        $stmt->close();
    } catch (Throwable $e) {
        error_log('recommendation behavior update failed: ' . $e->getMessage());
    }
}

function recommendation_add_category(
    array &$profile,
    string $category,
    float $weight,
    string $source
): void {
    $label = trim($category);
    if ($label === '') {
        return;
    }

    $key = strtolower($label);
    if (!isset($profile[$key])) {
        $profile[$key] = ['label' => $label, 'weight' => 0.0, 'source' => $source];
    }
    $profile[$key]['weight'] += $weight;

    $sourcePriority = ['interest' => 1, 'view' => 2, 'wishlist' => 3, 'purchase' => 4];
    if (($sourcePriority[$source] ?? 0) > ($sourcePriority[$profile[$key]['source']] ?? 0)) {
        $profile[$key]['source'] = $source;
    }
}

/** @return list<string> */
function recommendation_interests(mysqli $conn, int $userId): array
{
    $stmt = $conn->prepare(
        'SELECT interested_category_1, interested_category_2, interested_category_3
         FROM user_accounts WHERE user_id = ? LIMIT 1'
    );
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_row() ?? [];
    $stmt->close();

    $interests = [];
    foreach ($row as $value) {
        $category = trim((string)$value);
        if ($category !== '' && !in_array($category, $interests, true)) {
            $interests[] = $category;
        }
    }
    return $interests;
}

/** @return array{categories: array, products: array, interests: list<string>} */
function recommendation_build_context(mysqli $conn, int $userId): array
{
    $profile = [];
    $productSignals = [];
    $interests = recommendation_interests($conn, $userId);
    foreach ($interests as $category) {
        recommendation_add_category($profile, $category, 3.0, 'interest');
    }

    // A listing may have views, a save, or both. Score its categories only once.
    $stmt = $conn->prepare(
        'SELECT s.product_id, b.view_count, b.last_interacted_at, i.categories,
                w.product_id IS NOT NULL AS saved
         FROM (
             SELECT user_id, product_id FROM user_listing_behavior WHERE user_id = ? AND view_count > 0
             UNION
             SELECT user_id, product_id FROM wishlist WHERE user_id = ?
         ) s
         JOIN INVENTORY i ON i.product_id = s.product_id
         LEFT JOIN user_listing_behavior b ON b.user_id = s.user_id AND b.product_id = s.product_id
         LEFT JOIN wishlist w ON w.user_id = s.user_id AND w.product_id = s.product_id'
    );
    $stmt->bind_param('ii', $userId, $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    $now = time();
    while ($row = $result->fetch_assoc()) {
        $views = min(5, max(0, (int)$row['view_count']));
        $saved = (bool)$row['saved'];
        $ageDays = max(0.0, ($now - (strtotime((string)$row['last_interacted_at']) ?: $now)) / 86400);
        $weight = ($views * 0.75 + ($saved ? 5.0 : 0.0)) * max(0.25, 1.0 - $ageDays / 120);
        foreach (inventory_string_list($row['categories']) as $category) {
            recommendation_add_category($profile, $category, $weight, $saved ? 'wishlist' : 'view');
        }
        $productSignals[(int)$row['product_id']] = ['views' => $views, 'wishlisted' => $saved];
    }
    $stmt->close();

    $purchaseStmt = $conn->prepare(
        'SELECT categories FROM INVENTORY WHERE sold_to = ? AND sold = 1'
    );
    if ($purchaseStmt) {
        $purchaseStmt->bind_param('i', $userId);
        $purchaseStmt->execute();
        $result = $purchaseStmt->get_result();
        while ($row = $result->fetch_assoc()) {
            foreach (inventory_string_list($row['categories'] ?? null) as $category) {
                recommendation_add_category($profile, $category, 8.0, 'purchase');
            }
        }
        $purchaseStmt->close();
    }

    return [
        'categories' => $profile,
        'products' => $productSignals,
        'interests' => $interests,
    ];
}

/**
 * @return array{score: float, personalized: bool, reason: string}
 */
function recommendation_score_listing(array $row, array $context): array
{
    $matched = [];
    foreach (inventory_string_list($row['categories'] ?? null) as $category) {
        $key = strtolower($category);
        if (isset($context['categories'][$key])) {
            $matched[] = $context['categories'][$key];
        }
    }

    usort($matched, static fn(array $a, array $b): int => $b['weight'] <=> $a['weight']);
    $affinity = 0.0;
    foreach ($matched as $index => $match) {
        $affinity += (float)$match['weight'] * ($index === 0 ? 1.0 : 0.2);
    }

    $productId = (int)($row['product_id'] ?? 0);
    $exact = $context['products'][$productId] ?? null;
    if ($exact) {
        $affinity += min(2.0, ((int)$exact['views']) * 0.35);
        if (!empty($exact['wishlisted'])) {
            $affinity += 4.0;
        }
    }

    $popularity = log(1 + max(0, (int)($row['wishlisted'] ?? 0))) * 0.8
        + log(1 + max(0, (int)($row['view_count'] ?? 0))) * 0.25;
    $listedAt = strtotime((string)($row['date_listed'] ?? '')) ?: 0;
    $ageDays = $listedAt > 0 ? max(0.0, (time() - $listedAt) / 86400) : 90.0;
    $freshness = max(0.0, 2.5 - ($ageDays / 14));

    if (!empty($exact['wishlisted'])) {
        $reason = 'In your wishlist';
    } elseif (!empty($matched)) {
        $reason = 'Based on your activity in ' . $matched[0]['label'];
    } elseif ($popularity >= $freshness) {
        $reason = 'Popular on campus';
    } else {
        $reason = 'Recently listed';
    }

    return [
        'score' => round($affinity + $popularity + $freshness, 4),
        'personalized' => $affinity > 0,
        'reason' => $reason,
    ];
}
