<?php
declare(strict_types=1);

/** Max Active listings per seller, and separately max Drafts (every path into either status checks this). */
const MAX_LISTINGS_PER_STATUS = 25;

/**
 * Count the seller's listings in a status while holding a lock on their account row.
 *
 * Must run inside a transaction. Two concurrent creates/activations would
 * otherwise both read a count of 24 and both insert, overshooting the cap; the
 * row lock makes the second one wait until the first commits and then count it.
 */
function listing_cap_locked_count(mysqli $conn, int $sellerId, string $status, int $excludeProductId = 0): int
{
    $lock = $conn->prepare('SELECT user_id FROM user_accounts WHERE user_id = ? FOR UPDATE');
    $lock->bind_param('i', $sellerId);
    $lock->execute();
    $lock->store_result();
    $lock->close();

    return listing_cap_count($conn, $sellerId, $status, $excludeProductId);
}

/** Unlocked count, for a fast early rejection before any uploads are saved. */
function listing_cap_count(mysqli $conn, int $sellerId, string $status, int $excludeProductId = 0): int
{
    $stmt = $conn->prepare(
        "SELECT COUNT(*) AS cnt FROM INVENTORY WHERE seller_id = ? AND item_status = ? AND product_id != ?"
    );
    $stmt->bind_param('isi', $sellerId, $status, $excludeProductId);
    $stmt->execute();
    $count = (int)$stmt->get_result()->fetch_assoc()['cnt'];
    $stmt->close();
    return $count;
}

/** @param string $action what the seller was trying to do, e.g. "creating a new one" */
function listing_cap_error(string $action, string $status): string
{
    if ($status === 'Draft') {
        return 'You have reached the maximum of ' . MAX_LISTINGS_PER_STATUS
            . " drafts. Please publish or delete a draft before {$action}.";
    }
    return 'You have reached the maximum of ' . MAX_LISTINGS_PER_STATUS
        . " active listings. Please deactivate or remove an existing listing before {$action}.";
}
