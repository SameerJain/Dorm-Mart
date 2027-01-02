<?php
declare(strict_types=1);

// #259 Seller Listing Reminders: a stale active listing (>=14 days, no saves,
// messages, or purchase requests) produces exactly one reminder; recent, sold,
// and interested listings produce none; rerun is idempotent.

require __DIR__ . '/support/integration_harness.php';
require __DIR__ . '/../helpers/notifications.php';

harness_start('stalelisting', 2);

// Listings carry Buffalo dates. Put MySQL's own date a day ahead, as UTC is every evening.
$conn->query('SET timestamp = UNIX_TIMESTAMP() + 86400');

function stale_listing(string $title, int $daysAgo, string $status = 'Active', int $sold = 0): int
{
    global $conn;
    $stmt = $conn->prepare(
        "INSERT INTO INVENTORY (title, seller_id, listing_price, item_status, sold, date_listed)
         VALUES (?, 1, 25, ?, ?, ? - INTERVAL ? DAY)"
    );
    $today = campus_date();
    $stmt->bind_param('ssisi', $title, $status, $sold, $today, $daysAgo);
    $stmt->execute();
    $id = (int)$conn->insert_id;
    $stmt->close();
    return $id;
}

$stale = stale_listing('Stale lamp', 15);
$recent = stale_listing('Recent chair', 13);
$sold = stale_listing('Sold desk', 20, 'Sold', 1);
$wished = stale_listing('Wished shelf', 15);
$chatted = stale_listing('Chatted table', 15);
$scheduled = stale_listing('Scheduled couch', 15);

$conn->query("INSERT INTO wishlist (user_id, product_id) VALUES (2, $wished)");
$conn->query("INSERT INTO conversations (user1_id, user2_id, product_id, user1_fname, user2_fname)
              VALUES (1, 2, $chatted, 'Harness', 'Harness')");
$conn->query("INSERT INTO scheduled_purchase_requests
              (inventory_product_id, seller_user_id, buyer_user_id, meet_location, meeting_at, verification_code)
              VALUES ($scheduled, 1, 2, 'North Campus', UTC_TIMESTAMP() + INTERVAL 1 DAY, 'S1A1')");

notification_stale_listings($conn, 1);

function stale_count(int $productId): int
{
    return (int)row(
        "SELECT COUNT(*) AS n FROM notifications WHERE idempotency_key = 'stale-listing-$productId'"
    )['n'];
}

check(stale_count($stale) === 1, 'stale listing produces exactly one reminder');
check(stale_count($recent) === 0, '13-day-old listing produces no reminder');
check(stale_count($sold) === 0, 'sold listing produces no reminder');
check(stale_count($wished) === 0, 'wishlisted listing produces no reminder');
check(stale_count($chatted) === 0, 'listing with messages produces no reminder');
check(stale_count($scheduled) === 0, 'listing with a purchase request produces no reminder');

$type = row("SELECT type, recipient_user_id FROM notifications WHERE idempotency_key = 'stale-listing-$stale'");
check(($type['type'] ?? '') === 'listing_stale' && (int)($type['recipient_user_id'] ?? 0) === 1, 'reminder targets the seller as listing_stale');

notification_stale_listings($conn, 1);
check(stale_count($stale) === 1, 'rerun is idempotent');

harness_finish();
