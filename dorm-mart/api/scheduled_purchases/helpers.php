<?php
declare(strict_types=1);

require_once __DIR__ . '/../chat/helpers.php';
require_once __DIR__ . '/../helpers/notifications.php';
require_once __DIR__ . '/../helpers/inventory.php';
require_once __DIR__ . '/../confirm_purchases/helpers.php';

/**
 * True once a meetup is over (30 minutes after its time, when Ongoing Purchases
 * files it under Past). The seller then closes it with the Confirm Purchase form.
 * If the buyer declined that form twice, cancelling is the only way left to free
 * the listing, so it stays open.
 */
const SCHEDULE_CANCEL_CLOSED_SQL = "(spr.meeting_at <= NOW() - INTERVAL 30 MINUTE
    AND (SELECT COUNT(*) FROM confirm_purchase_requests declined
          WHERE declined.scheduled_request_id = spr.request_id AND declined.status = 'buyer_declined') < 2)";

function scheduled_purchase_has_active_accepted(mysqli $conn, int $productId, int $excludeRequestId): bool
{
    $stmt = $conn->prepare('
        SELECT COUNT(*) as cnt
        FROM scheduled_purchase_requests spr
        WHERE spr.inventory_product_id = ?
          AND spr.status = \'accepted\'
          AND spr.request_id != ?
          AND COALESCE((
            SELECT CASE
              WHEN cpr.status IN (\'buyer_accepted\', \'auto_accepted\') AND cpr.is_successful = 0 THEN 0
              ELSE 1
            END
            FROM confirm_purchase_requests cpr
            WHERE cpr.scheduled_request_id = spr.request_id
            ORDER BY cpr.confirm_request_id DESC
            LIMIT 1
          ), 1) = 1
    ');

    $stmt->bind_param('ii', $productId, $excludeRequestId);
    $stmt->execute();
    $res = $stmt->get_result();
    $row = $res ? $res->fetch_assoc() : null;
    $stmt->close();

    return $row && (int)$row['cnt'] > 0;
}

/**
 * Hold a listing for an accepted Scheduled Purchase on the terms it had when the
 * seller scheduled it: marked Pending, with the snapshot's negotiable, trades and
 * meet-location settings, and the negotiated price if the listing was negotiable.
 * A listing that has meanwhile sold is left alone.
 */
function scheduled_purchase_reserve_listing(mysqli $conn, array $request): void
{
    $negotiable = (int)$request['snapshot_price_nego'] === 1;
    $set = [
        'item_status' => ['s', 'Pending'],
        'price_nego' => ['i', $negotiable ? 1 : 0],
        'trades' => ['i', (int)$request['snapshot_trades'] === 1 ? 1 : 0],
    ];
    $location = trim((string)($request['snapshot_meet_location'] ?? ''));
    if ($location !== '') {
        $set['item_location'] = ['s', $location];
    }
    if ($negotiable && $request['negotiated_price'] !== null) {
        $set['listing_price'] = ['d', (float)$request['negotiated_price']];
    }

    $assignments = implode(', ', array_map(static fn(string $column): string => "$column = ?", array_keys($set)));
    $stmt = $conn->prepare("UPDATE INVENTORY SET $assignments WHERE product_id = ? AND item_status <> 'Sold'");
    $values = array_column($set, 1);
    $values[] = (int)$request['inventory_product_id'];
    $stmt->bind_param(implode('', array_column($set, 0)) . 'i', ...$values);
    $stmt->execute();
    $stmt->close();
}

/**
 * Put a listing back on sale once the schedule holding it has ended, unless
 * another accepted schedule still holds it, and tell the people who wishlisted it.
 * $reason names the ending for the notice's idempotency key ("cancel", "confirm",
 * "decline"); $skipUserId is left out of the notice. Returns whether it was released.
 */
function scheduled_purchase_release_listing(mysqli $conn, int $productId, int $endedRequestId, string $reason, ?int $skipUserId = null): bool
{
    if ($productId <= 0 || scheduled_purchase_has_active_accepted($conn, $productId, $endedRequestId)) {
        return false;
    }

    $stmt = $conn->prepare("UPDATE INVENTORY SET item_status = 'Active' WHERE product_id = ? AND item_status = 'Pending'");
    $stmt->bind_param('i', $productId);
    $stmt->execute();
    $released = $stmt->affected_rows > 0;
    $stmt->close();
    if (!$released) {
        return false;
    }

    $itemStmt = $conn->prepare('SELECT title, photos FROM INVENTORY WHERE product_id = ? LIMIT 1');
    $itemStmt->bind_param('i', $productId);
    $itemStmt->execute();
    $item = $itemStmt->get_result()->fetch_assoc() ?: [];
    $itemStmt->close();

    $title = (string)($item['title'] ?? 'Item');
    notification_for_wishlist($conn, $productId, [
        'type' => 'item_back_on_sale', 'title' => $title, 'message' => $title . ' is back on sale.',
        'image_url' => inventory_first_photo($item['photos'] ?? null),
        'severity' => 'success', 'destination' => '/app/viewProduct/' . $productId,
        'idempotency_key' => 'back-on-sale-' . $reason . '-' . $endedRequestId,
    ], $skipUserId);
    return true;
}

/**
 * Whether the listing has a schedule still in play: one awaiting the buyer's
 * answer, or an accepted one whose latest confirmation has not ended it.
 */
function scheduled_purchase_has_open_request(mysqli $conn, int $productId): bool
{
    $stmt = $conn->prepare("
        SELECT COUNT(*) as cnt
        FROM scheduled_purchase_requests spr
        WHERE spr.inventory_product_id = ?
          AND (
            spr.status = 'pending'
            OR (
              spr.status = 'accepted'
              AND COALESCE((
                SELECT CASE
                  WHEN cpr.status IN ('buyer_accepted', 'auto_accepted') AND cpr.is_successful = 0 THEN 0
                  ELSE 1
                END
                FROM confirm_purchase_requests cpr
                WHERE cpr.scheduled_request_id = spr.request_id
                ORDER BY cpr.confirm_request_id DESC
                LIMIT 1
              ), 1) = 1
            )
          )
    ");
    $stmt->bind_param('i', $productId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    return $row && (int)$row['cnt'] > 0;
}

/**
 * Status of the newest Confirm Purchase form. One past its 24 hours is
 * auto-accepted first, so cancelling cannot undo a sale that already stands.
 * Runs inside the caller's transaction, which must commit to keep that.
 */
function scheduled_purchase_settle_confirm_status(mysqli $conn, int $requestId): ?string
{
    $stmt = $conn->prepare(
        'SELECT confirm_request_id, scheduled_request_id, status, expires_at
           FROM confirm_purchase_requests
          WHERE scheduled_request_id = ?
          ORDER BY confirm_request_id DESC
          LIMIT 1
          FOR UPDATE'
    );
    $stmt->bind_param('i', $requestId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    return $row ? (string)auto_finalize_confirm_request($conn, $row)['status'] : null;
}

function scheduled_purchase_now_utc_atom(): string
{
    return (new DateTime('now', new DateTimeZone('UTC')))->format(DateTime::ATOM);
}

/**
 * Every scheduled purchase the user takes part in as $role ('buyer' or
 * 'seller'), newest first. The other party's name comes back under their role
 * name; only the buyer's list says whether the item was reviewed.
 */
function scheduled_purchase_list(mysqli $conn, int $userId, string $role): array
{
    $other = $role === 'buyer' ? 'seller' : 'buyer';
    $role = $other === 'seller' ? 'buyer' : 'seller';
    $confirmExists = 'EXISTS (SELECT 1 FROM confirm_purchase_requests cpr WHERE cpr.scheduled_request_id = spr.request_id AND ';
    $reviewColumn = $role === 'buyer'
        ? ', EXISTS (SELECT 1 FROM product_reviews pr WHERE pr.product_id = spr.inventory_product_id
                AND pr.buyer_user_id = spr.buyer_user_id) AS has_review'
        : '';

    $cancelClosed = SCHEDULE_CANCEL_CLOSED_SQL;
    $stmt = $conn->prepare(
        "SELECT spr.request_id, spr.inventory_product_id, spr.seller_user_id, spr.buyer_user_id,
                {$cancelClosed} AS cancel_closed, spr.conversation_id, spr.meet_location, spr.meeting_at, spr.verification_code,
                spr.description, spr.status, spr.buyer_response_at, spr.created_at, spr.updated_at,
                spr.negotiated_price, spr.is_trade, spr.trade_item_description, spr.canceled_by_user_id,
                inv.title AS item_title, inv.photos AS item_photos, inv.listing_price AS item_listing_price,
                other.first_name AS other_first_name, other.last_name AS other_last_name,
                canceler.first_name AS canceled_by_first_name, canceler.last_name AS canceled_by_last_name,
                {$confirmExists} cpr.status IN ('buyer_accepted', 'auto_accepted', 'payment_completed')
                    AND cpr.is_successful = 1) AS has_completed_confirm,
                {$confirmExists} cpr.status IN ('buyer_accepted', 'auto_accepted')
                    AND cpr.is_successful = 0) AS has_unsuccessful_confirm
                {$reviewColumn}
           FROM scheduled_purchase_requests spr
           LEFT JOIN INVENTORY inv ON inv.product_id = spr.inventory_product_id
           LEFT JOIN user_accounts other ON other.user_id = spr.{$other}_user_id
           LEFT JOIN user_accounts canceler ON canceler.user_id = spr.canceled_by_user_id
          WHERE spr.{$role}_user_id = ?
          ORDER BY spr.created_at DESC"
    );
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $res = $stmt->get_result();

    $nullableInt = static fn($value): ?int => $value !== null ? (int)$value : null;
    $records = [];
    while ($row = $res->fetch_assoc()) {
        $record = [
            'request_id' => (int)$row['request_id'],
            'inventory_product_id' => $nullableInt($row['inventory_product_id']),
            'seller_user_id' => $nullableInt($row['seller_user_id']),
            'buyer_user_id' => $nullableInt($row['buyer_user_id']),
            'conversation_id' => $nullableInt($row['conversation_id']),
            'meet_location' => $row['meet_location'] ?? '',
            'meeting_at' => dm_utc_atom($row['meeting_at']),
            'verification_code' => (string)$row['verification_code'],
            'description' => isset($row['description']) ? (string)$row['description'] : null,
            'status' => (string)$row['status'],
            'can_cancel' => in_array($row['status'], ['pending', 'accepted'], true) && (int)$row['cancel_closed'] === 0,
            'buyer_response_at' => dm_utc_atom($row['buyer_response_at']),
            'created_at' => dm_utc_atom($row['created_at']) ?? $row['created_at'],
            'updated_at' => $row['updated_at'],
            'negotiated_price' => isset($row['negotiated_price']) ? (float)$row['negotiated_price'] : null,
            'is_trade' => (int)$row['is_trade'] === 1,
            'trade_item_description' => isset($row['trade_item_description']) ? (string)$row['trade_item_description'] : null,
            'canceled_by' => $row['canceled_by_user_id'] === null ? null : [
                'user_id' => (int)$row['canceled_by_user_id'],
                'first_name' => (string)($row['canceled_by_first_name'] ?? ''),
                'last_name' => (string)($row['canceled_by_last_name'] ?? ''),
            ],
            'has_completed_confirm' => (int)$row['has_completed_confirm'] === 1,
            'has_unsuccessful_confirm' => (int)$row['has_unsuccessful_confirm'] === 1,
        ];
        if ($role === 'buyer') {
            $record['has_review'] = (int)$row['has_review'] === 1;
        }
        $record['item'] = [
            'title' => $row['item_title'] ?? 'Deleted listing',
            'photos' => inventory_json_array($row['item_photos'] ?? null),
            'listing_price' => isset($row['item_listing_price']) ? (float)$row['item_listing_price'] : null,
        ];
        $record[$other] = [
            'first_name' => $row['other_first_name'] ?? 'Deleted User',
            'last_name' => $row['other_last_name'] ?? '',
        ];
        $records[] = $record;
    }
    $stmt->close();

    return $records;
}

function scheduled_purchase_user_display_name(mysqli $conn, int $userId): string
{
    $names = chat_display_names($conn, [$userId]);
    return $names[$userId] ?? ('User ' . $userId);
}

function scheduled_purchase_conversation_participants(mysqli $conn, int $conversationId): ?array
{
    $stmt = $conn->prepare('SELECT user1_id, user2_id FROM conversations WHERE conv_id = ? LIMIT 1');

    $stmt->bind_param('i', $conversationId);
    $stmt->execute();
    $res = $stmt->get_result();
    $row = $res ? $res->fetch_assoc() : null;
    $stmt->close();

    return $row ?: null;
}

/**
 * Cancel every schedule still in play for a user who is leaving the
 * marketplace (account deleted or banned): pending requests and accepted ones
 * whose sale has not completed. Pending Confirm Purchase forms are voided, the
 * other party is told, and items this user had reserved go back on sale.
 *
 * Runs inside the caller's transaction. A Stripe payment that still succeeds
 * later is refunded by the webhook, which treats a cancelled schedule as inactive.
 *
 * @return int number of schedules cancelled
 */
function scheduled_purchase_cancel_all_for_user(mysqli $conn, int $userId, string $counterpartMessage): int
{
    $stmt = $conn->prepare(
        "SELECT spr.request_id, spr.status, spr.seller_user_id, spr.buyer_user_id,
                spr.inventory_product_id, inv.title, inv.photos
           FROM scheduled_purchase_requests spr
           LEFT JOIN INVENTORY inv ON inv.product_id = spr.inventory_product_id
          WHERE (spr.seller_user_id = ? OR spr.buyer_user_id = ?)
            AND spr.status IN ('pending', 'accepted')
          FOR UPDATE"
    );
    $stmt->bind_param('ii', $userId, $userId);
    $stmt->execute();
    $schedules = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    $cancel = $conn->prepare(
        "UPDATE scheduled_purchase_requests SET status = 'cancelled', canceled_by_user_id = NULL
          WHERE request_id = ? AND status IN ('pending', 'accepted')"
    );
    $void = $conn->prepare(
        "UPDATE confirm_purchase_requests SET status = 'seller_cancelled'
          WHERE scheduled_request_id = ? AND status = 'pending'"
    );
    if (!$cancel || !$void) throw new RuntimeException('Failed to prepare schedule cancellation');

    $cancelled = 0;
    foreach ($schedules as $schedule) {
        $requestId = (int)$schedule['request_id'];
        // A completed sale stays completed; only unfinished schedules are cancelled.
        if (in_array(scheduled_purchase_settle_confirm_status($conn, $requestId),
                ['buyer_accepted', 'auto_accepted', 'payment_completed'], true)) {
            continue;
        }

        $cancel->bind_param('i', $requestId);
        $cancel->execute();
        if ($cancel->affected_rows !== 1) continue;
        $cancelled++;
        $void->bind_param('i', $requestId);
        $void->execute();
        notification_cancel_schedule($conn, $requestId);
        notification_clear_prompt($conn, $requestId, 'schedule_request');
        notification_clear_prompt($conn, $requestId, 'confirm_request');

        $productId = (int)($schedule['inventory_product_id'] ?? 0);
        $title = (string)($schedule['title'] ?? 'Scheduled purchase');
        $image = inventory_first_photo($schedule['photos'] ?? null);
        $counterpartId = (int)$schedule['seller_user_id'] === $userId
            ? (int)$schedule['buyer_user_id']
            : (int)$schedule['seller_user_id'];
        if ($counterpartId > 0) {
            notification_insert($conn, [
                'recipient_user_id' => $counterpartId, 'type' => 'schedule_cancelled',
                'product_id' => $productId > 0 ? $productId : null, 'scheduled_request_id' => $requestId,
                'title' => $title, 'message' => $counterpartMessage, 'image_url' => $image,
                'severity' => 'urgent', 'destination' => '/app/seller-dashboard/ongoing-purchases',
                'idempotency_key' => 'schedule-cancelled-' . $requestId,
            ]);
        }

        // Only an accepted schedule was holding the listing.
        if ($schedule['status'] === 'accepted') {
            scheduled_purchase_release_listing($conn, $productId, $requestId, 'cancel', $userId);
        }
    }
    $cancel->close();
    $void->close();

    return $cancelled;
}
