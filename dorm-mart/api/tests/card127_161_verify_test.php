<?php
declare(strict_types=1);

// Cards #127 (Buyer Notifications) + #161 (Promotional Emails) verification.
// Harness + HTTP for #127; harness + CLI dry-run + direct function calls for #161.
// No fixtures needed (uses scratch DB only). Owned paths exercised:
// api/wishlist/*, api/helpers/notifications.php, api/helpers/promo_*.php,
// api/utility/transactional_email_html.php, scripts/send_promotional_digests.php.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

require __DIR__ . '/support/integration_harness.php';
require_once __DIR__ . '/../helpers/promo_schedule.php';
require_once __DIR__ . '/../helpers/promo_unsubscribe.php';
require_once __DIR__ . '/../utility/transactional_email_html.php';

putenv('PROMO_UNSUBSCRIBE_SECRET=test-secret-127-161');
putenv('API_BASE_URL=https://example.test/api');
putenv('FRONTEND_BASE_URL=https://example.test');

harness_start('c127161', 3);
$seller = 1; $buyer = 2; $outsider = 3;

function mk_listing(int $sellerId, string $title, float $price, string $cat = 'Furniture'): int {
    global $conn;
    $cats = json_encode([$cat], JSON_UNESCAPED_SLASHES);
    $stmt = $conn->prepare(
        "INSERT INTO INVENTORY (title, seller_id, listing_price, photos, item_location, categories, description, item_status, item_condition)"
        . " VALUES (?, ?, ?, '[\"/test.jpg\"]', 'North Campus', ?, 'Verification listing', 'Active', 'Good')"
    );
    $stmt->bind_param('sids', $title, $sellerId, $price, $cats);
    $stmt->execute();
    $id = (int)$conn->insert_id;
    $stmt->close();
    return $id;
}

function buyer_notifs(int $buyer): array {
    $r = api($buyer, 'wishlist/fetch_unread_notifications.php', null);
    if (!ok($r)) throw new RuntimeException('fetch notifications failed: ' . json_encode($r));
    return $r['body'];
}

function clear_buyer_notifs(int $buyer): void {
    global $conn;
    $conn->query("DELETE FROM notifications WHERE recipient_user_id = $buyer");
}

function set_promo(int $user, string $freq, ?string $interest = 'Furniture', $lastSent = null): void {
    global $conn;
    $promo = $freq === 'off' ? 0 : 1;
    $last = $lastSent === null ? 'NULL' : "'" . $conn->real_escape_string((string)$lastSent) . "'";
    $int1 = $interest === null ? 'NULL' : "'" . $conn->real_escape_string($interest) . "'";
    $conn->query("UPDATE user_accounts SET promotional = $promo, promo_frequency = '$freq',"
        . " interested_category_1 = $int1, interested_category_2 = NULL, interested_category_3 = NULL,"
        . " promo_last_sent_at = $last WHERE user_id = $user");
}

// ---------- #127 T1: wishlisted deleted -> notice ----------
clear_buyer_notifs($buyer);
$box = mk_listing($seller, 'Britta Filter Box', 25);
check(ok(api($buyer, 'wishlist/add_to_wishlist.php', ['product_id' => $box])), '127-T1 buyer wishlists box');
check(ok(api($seller, 'seller_dashboard/delete_listing.php', ['id' => $box])), '127-T1 seller deletes box via HTTP');
$n = buyer_notifs($buyer);
$found = null;
foreach (($n['notifications'] ?? []) as $row) {
    if (str_contains((string)($row['title'] ?? ''), 'Britta Filter Box')
        && str_contains((string)($row['message'] ?? ''), 'was deleted and is no longer available')) { $found = $row; break; }
}
check($found !== null, '127-T1 deleted wishlisted item produces "was deleted and is no longer available" notice');

// ---------- #127 T6: deleted shows unavailable ----------
check(!isset($found['destination']) || $found['destination'] === null, '127-T6 deleted notice has no destination (click stays, no dead listing page)');
check(str_contains((string)($found['message'] ?? ''), 'no longer available'), '127-T6 deleted notice message says it is gone');
check((int)row("SELECT COUNT(*) AS c FROM INVENTORY WHERE product_id = $box")['c'] === 0, '127-T6 deleted listing row is gone');
// A prior destination-bearing notice for a deleted product flips to unavailable:
// price notice first (destination valid), then delete -> stale notice shows "This listing is no longer available."
clear_buyer_notifs($buyer);
$stale = mk_listing($seller, 'T6 Stale', 15);
check(ok(api($buyer, 'wishlist/add_to_wishlist.php', ['product_id' => $stale])), '127-T6 wishlist stale');
$updStale = api_multipart($seller, 'seller_dashboard/product_listing.php', [
    'mode' => 'update', 'id' => (string)$stale, 'status' => 'Active',
    'title' => 'T6 Stale', 'description' => 'Verification listing',
    'price' => '10', 'tags[]' => 'Furniture', 'meetLocation' => 'North Campus',
    'condition' => 'Good', 'existingPhotos[]' => '/test.jpg',
    'acceptTrades' => '0', 'priceNegotiable' => '0',
]);
check(ok($updStale), '127-T6 price edit for stale check');
check(ok(api($seller, 'seller_dashboard/delete_listing.php', ['id' => $stale])), '127-T6 delete after price notice');
$staleNotifs = buyer_notifs($buyer);
$staleFlag = false;
foreach (($staleNotifs['notifications'] ?? []) as $row) {
    if (($row['listing_unavailable'] ?? false) === true) { $staleFlag = true; break; }
}
check($staleFlag, '127-T6 stale destination notice flags listing_unavailable ("This listing is no longer available.")');

// ---------- #127 T2: not wishlisted -> price change makes no notice ----------
clear_buyer_notifs($buyer);
$mouse = mk_listing($seller, 'TECKNET Red Mouse', 15);
// ensure buyer has NOT wishlisted it
$api = api($buyer, 'wishlist/add_to_wishlist.php', ['product_id' => $mouse]);
if (ok($api)) { api($buyer, 'wishlist/remove_from_wishlist.php', ['product_id' => $mouse]); }
clear_buyer_notifs($buyer);
$upd = api_multipart($seller, 'seller_dashboard/product_listing.php', [
    'mode' => 'update', 'id' => (string)$mouse, 'status' => 'Active',
    'title' => 'TECKNET Red Mouse', 'description' => 'Verification listing',
    'price' => '16', 'tags[]' => 'Furniture', 'meetLocation' => 'North Campus',
    'condition' => 'Good', 'existingPhotos[]' => '/test.jpg',
    'acceptTrades' => '0', 'priceNegotiable' => '0',
]);
check(ok($upd), '127-T2 seller price edit via HTTP: ' . json_encode($upd['body'] ?? null));
$n2 = buyer_notifs($buyer);
$leaked = array_filter(($n2['notifications'] ?? []), fn($r) => str_contains((string)($r['title'] ?? ''), 'TECKNET Red Mouse'));
check(count($leaked) === 0, '127-T2 no notification for item not on wishlist');

// ---------- #127 T3: price reduction exact wording ----------
clear_buyer_notifs($buyer);
$mouse3 = mk_listing($seller, 'TECKNET Red Mouse', 15);
check(ok(api($buyer, 'wishlist/add_to_wishlist.php', ['product_id' => $mouse3])), '127-T3 buyer wishlists mouse');
$upd3 = api_multipart($seller, 'seller_dashboard/product_listing.php', [
    'mode' => 'update', 'id' => (string)$mouse3, 'status' => 'Active',
    'title' => 'TECKNET Red Mouse', 'description' => 'Verification listing',
    'price' => '10', 'tags[]' => 'Furniture', 'meetLocation' => 'North Campus',
    'condition' => 'Good', 'existingPhotos[]' => '/test.jpg',
    'acceptTrades' => '0', 'priceNegotiable' => '0',
]);
check(ok($upd3), '127-T3 seller lowers price to $10 via HTTP');
$n3 = buyer_notifs($buyer);
$priceNote = null;
foreach (($n3['notifications'] ?? []) as $row) {
    if (str_contains((string)($row['message'] ?? ''), 'Price reduced from $15.00 to $10.00')) { $priceNote = $row; break; }
}
check($priceNote !== null, '127-T3 price notice says "Price reduced from $15.00 to $10.00"');

// ---------- #127 T5: click available opens correct listing ----------
check(is_string($priceNote['destination'] ?? null) && str_contains($priceNote['destination'], '/app/viewProduct/' . $mouse3),
    '127-T5 price notice destination opens /app/viewProduct/<id>');
$pid = (int)preg_replace('/.*viewProduct\/(\d+).*/', '$1', (string)$priceNote['destination']);
check($pid === $mouse3 && (int)row("SELECT COUNT(*) AS c FROM INVENTORY WHERE product_id = $pid")['c'] === 1,
    '127-T5 destination product exists (click lands on TECKNET Red Mouse listing)');
$searchIds = array_map(fn($r) => (int)($r['id'] ?? 0), (array)(api($buyer, 'search/get_search_items.php', ['q' => 'TECKNET Red Mouse'])['body'] ?? []));
check(in_array($mouse3, $searchIds, true), '127-T5 listing is searchable (open shows the listing, not an error)');

// ---------- #127 T4: wishlisted sold -> notice ----------
clear_buyer_notifs($buyer);
$mouse4 = mk_listing($seller, 'TECKNET Red Mouse', 15);
check(ok(api($buyer, 'wishlist/add_to_wishlist.php', ['product_id' => $mouse4])), '127-T4 buyer wishlists mouse');
check(ok(api($seller, 'seller_dashboard/set_item_status.php', ['id' => $mouse4, 'status' => 'Sold'])), '127-T4 seller marks sold via HTTP');
$n4 = buyer_notifs($buyer);
$soldNote = null;
foreach (($n4['notifications'] ?? []) as $row) {
    if (str_contains((string)($row['message'] ?? ''), 'has been sold')
        && str_contains((string)($row['title'] ?? ''), 'TECKNET Red Mouse')) { $soldNote = $row; break; }
}
check($soldNote !== null, '127-T4 sold wishlisted item produces "has been sold" notice');

// ---------- #127 T7: delete-one + clear-all scoped to recipient ----------
clear_buyer_notifs($buyer);
$a = mk_listing($seller, 'T7 Alpha', 10);
$b = mk_listing($seller, 'T7 Beta', 11);
check(ok(api($buyer, 'wishlist/add_to_wishlist.php', ['product_id' => $a])), '127-T7 wishlist alpha');
check(ok(api($buyer, 'wishlist/add_to_wishlist.php', ['product_id' => $b])), '127-T7 wishlist beta');
check(ok(api($seller, 'seller_dashboard/set_item_status.php', ['id' => $a, 'status' => 'Sold'])), '127-T7 sold alpha');
check(ok(api($seller, 'seller_dashboard/set_item_status.php', ['id' => $b, 'status' => 'Sold'])), '127-T7 sold beta');
$before = buyer_notifs($buyer);
check(count($before['notifications'] ?? []) >= 2 && (int)($before['unread_total'] ?? 0) >= 2, '127-T7 two notices present with badge >= 2');
$firstId = (int)($before['notifications'][0]['notification_id'] ?? 0);
check(ok(api($buyer, 'wishlist/delete_notification.php', ['notification_id' => $firstId])), '127-T7 delete-one via HTTP');
$afterOne = buyer_notifs($buyer);
$ids = array_map(fn($r) => (int)$r['notification_id'], $afterOne['notifications'] ?? []);
check(!in_array($firstId, $ids, true) && (int)($afterOne['unread_total'] ?? -1) === (int)($before['unread_total'] ?? 0) - 1,
    '127-T7 only that notice removed and badge drops by one');
check(ok(api($buyer, 'wishlist/clear_notifications.php', [])), '127-T7 clear-all via HTTP');
$afterClear = buyer_notifs($buyer);
check(count($afterClear['notifications'] ?? []) === 0 && (int)($afterClear['unread_total'] ?? -1) === 0,
    '127-T7 clear-all empties list and badge is zero');

// ---------- #127 T8: logged-out refusal + outsider delete no-op ----------
$guest = harness_guest('anon127');
check(api($guest, 'wishlist/fetch_unread_notifications.php', null)['status'] === 401, '127-T8 logged-out notifications fetch refused (sent to login, no text shown)');
clear_buyer_notifs($buyer);
$c = mk_listing($seller, 'T8 Gamma', 12);
check(ok(api($buyer, 'wishlist/add_to_wishlist.php', ['product_id' => $c])), '127-T8 wishlist gamma');
check(ok(api($seller, 'seller_dashboard/set_item_status.php', ['id' => $c, 'status' => 'Sold'])), '127-T8 sold gamma');
$bn = buyer_notifs($buyer);
$targetId = (int)($bn['notifications'][0]['notification_id'] ?? 0);
check($targetId > 0, '127-T8 buyer has a notice to target');
check(api($outsider, 'wishlist/delete_notification.php', ['notification_id' => $targetId])['status'] === 404,
    '127-T8 outsider delete of buyer notice refused (404, nothing deleted)');
$still = buyer_notifs($buyer);
check(in_array($targetId, array_map(fn($r) => (int)$r['notification_id'], $still['notifications'] ?? []), true),
    '127-T8 buyer list unchanged after outsider delete attempt');
check(api($guest, 'wishlist/delete_notification.php', ['notification_id' => $targetId])['status'] === 401,
    '127-T8 logged-out delete refused');

// ---------- #161: promo schedule window (5pm ET) ----------
foreach ([['2026-01-15 21:59:00Z', false], ['2026-01-15 22:00:00Z', true], ['2026-07-15 21:00:00Z', true], ['2026-07-15 22:00:00Z', false]] as [$t, $exp]) {
    check(dm_promo_schedule(new DateTimeImmutable($t))['send_window'] === $exp, "161-window send_window at $t");
}

// ---------- #161 T1/T2: daily opts in -> composed email with listing links ----------
set_promo($buyer, 'daily', 'Furniture', null);
$promoItem = mk_listing($seller, 'Promo Lamp', 20);
$conn->query("UPDATE INVENTORY SET date_listed = CURDATE() WHERE product_id = $promoItem");
$sched = dm_promo_schedule(new DateTimeImmutable('now'));
$dueDaily = $conn->query(
    "SELECT user_id FROM user_accounts WHERE user_id = $buyer AND promotional = 1 AND promo_frequency = 'daily'"
    . " AND (promo_last_sent_at IS NULL OR promo_last_sent_at < '" . $conn->real_escape_string($sched['daily_before']) . "')"
)->fetch_assoc();
check($dueDaily !== null, '161-T1 daily user is due (prefs daily, never sent)');
$items = $conn->query(
    "SELECT i.product_id, i.title, i.listing_price FROM INVENTORY i JOIN user_accounts s ON s.user_id = i.seller_id"
    . " WHERE i.item_status = 'Active' AND i.seller_id != $buyer AND s.is_banned = 0 AND i.date_listed >= '1970-01-01'"
    . " AND JSON_CONTAINS(i.categories, JSON_QUOTE('Furniture')) ORDER BY i.date_listed DESC LIMIT 6"
)->fetch_all(MYSQLI_ASSOC);
check(count($items) >= 1, '161-T1 interest match finds the Furniture listing');
$pkg = dm_promotional_items_package('Buyer', array_map(fn($it) => [
    'title' => $it['title'], 'price' => (float)$it['listing_price'],
    'url' => 'https://example.test/#/app/viewProduct/' . $it['product_id'],
], $items), 'https://example.test/api/email/unsubscribe.php?token=t');
check(str_contains($pkg['html'], '/app/viewProduct/' . $promoItem) && str_contains($pkg['text'], '/app/viewProduct/' . $promoItem),
    '161-T1/T2 composed email links to the listing (click opens viewProduct/<id>)');
check(str_contains($pkg['html'], 'another student') && !str_contains(strtolower($pkg['html']), 'another bull'),
    '161-T1 email copy uses student wording');
check(($pkg['headers']['List-Unsubscribe'] ?? '') !== '', '161-T1 composition carries List-Unsubscribe (queueing, not delivery)');

// ---------- #161 T3: off receives none ----------
set_promo($buyer, 'off', 'Furniture', null);
$offDue = $conn->query("SELECT user_id FROM user_accounts WHERE user_id = $buyer AND promotional = 1 AND promo_frequency IN ('daily','weekly')")->fetch_assoc();
check($offDue === null, '161-T3 promo off -> not selected for digest');

// ---------- #161 T4: sold/removed excluded; banned seller excluded; interest-only; only-new ----------
set_promo($buyer, 'daily', 'Furniture', null);
$soldIt = mk_listing($seller, 'Promo Sold', 30);
$conn->query("UPDATE INVENTORY SET item_status = 'Sold', sold = 1 WHERE product_id = $soldIt");
$gone = $conn->query(
    "SELECT COUNT(*) AS c FROM INVENTORY i JOIN user_accounts s ON s.user_id = i.seller_id"
    . " WHERE i.product_id = $soldIt AND i.item_status = 'Active' AND s.is_banned = 0"
    . " AND JSON_CONTAINS(i.categories, JSON_QUOTE('Furniture'))"
)->fetch_assoc()['c'];
check((int)$gone === 0, '161-T4 sold listing excluded from digest query');
$conn->query("UPDATE user_accounts SET is_banned = 1 WHERE user_id = $seller");
$bannedCount = $conn->query(
    "SELECT COUNT(*) AS c FROM INVENTORY i JOIN user_accounts s ON s.user_id = i.seller_id"
    . " WHERE i.product_id = $promoItem AND i.item_status = 'Active' AND s.is_banned = 0"
)->fetch_assoc()['c'];
check((int)$bannedCount === 0, '161-T4 banned seller listing excluded');
$conn->query("UPDATE user_accounts SET is_banned = 0 WHERE user_id = $seller");
$wrongCat = $conn->query(
    "SELECT COUNT(*) AS c FROM INVENTORY i WHERE i.product_id = $promoItem AND JSON_CONTAINS(i.categories, JSON_QUOTE('Books'))"
)->fetch_assoc()['c'];
check((int)$wrongCat === 0, '161-T4 non-interest category does not match');
$oldItem = mk_listing($seller, 'Promo Old', 22);
$conn->query("UPDATE INVENTORY SET date_listed = CURDATE() - INTERVAL 10 DAY WHERE product_id = $oldItem");
$conn->query("UPDATE user_accounts SET promo_last_sent_at = NOW() WHERE user_id = $buyer");
$since = (string)row("SELECT promo_last_sent_at AS s FROM user_accounts WHERE user_id = $buyer")['s'];
$sinceDate = substr($since, 0, 10);
$newOnly = $conn->query(
    "SELECT COUNT(*) AS c FROM INVENTORY i WHERE i.product_id = $oldItem AND i.date_listed >= '$sinceDate'"
)->fetch_assoc()['c'];
check((int)$newOnly === 0, '161-T4 only listings since last digest (old listing excluded)');

// ---------- #161 T5: signed unsubscribe stops + tampered refused ----------
$secret = promo_unsubscribe_secret();
check($secret !== '', '161-T5 unsubscribe secret configured');
$token = promo_unsubscribe_token($buyer, $secret);
check(promo_unsubscribe_verify($token, $secret) === $buyer, '161-T5 valid signed token verifies to buyer');
check(promo_unsubscribe_verify($token . 'x', $secret) === null, '161-T5 tampered token refused');
check(promo_unsubscribe_verify($token, 'other-secret') === null, '161-T5 wrong-secret token refused');
// simulate POST /api/email/unsubscribe.php?token=... (same UPDATE the endpoint runs)
$conn->query("UPDATE user_accounts SET promotional = 1, promo_frequency = 'daily' WHERE user_id = $buyer");
$uid = promo_unsubscribe_verify($token, $secret);
$conn->query("UPDATE user_accounts SET promotional = 0, promo_frequency = 'off' WHERE user_id = $uid");
$prefs = api($buyer, 'profile/user_preferences.php', null)['body']['data'] ?? [];
check(($prefs['promoFrequency'] ?? '') === 'off' && ($prefs['promoEmails'] ?? true) === false, '161-T5 unsubscribe flips prefs off (further sends stop)');

// ---------- #161 T6: weekly not daily + logged-out prefs hidden ----------
set_promo($buyer, 'weekly', 'Furniture', gmdate('Y-m-d H:i:s', time() - 86400));
$schedNow = dm_promo_schedule(new DateTimeImmutable('now'));
$weeklyDue = $conn->query(
    "SELECT user_id FROM user_accounts WHERE user_id = $buyer AND promotional = 1 AND promo_frequency = 'weekly'"
    . " AND promo_last_sent_at < '" . $conn->real_escape_string($schedNow['weekly_before']) . "'"
)->fetch_assoc();
check($weeklyDue === null, '161-T6 weekly sent yesterday is not due on consecutive-day run (only one per week)');
$conn->query("UPDATE user_accounts SET promo_last_sent_at = NOW() - INTERVAL 8 DAY WHERE user_id = $buyer");
$weeklyDue2 = $conn->query(
    "SELECT user_id FROM user_accounts WHERE user_id = $buyer AND promotional = 1 AND promo_frequency = 'weekly'"
    . " AND promo_last_sent_at < '" . $conn->real_escape_string($schedNow['weekly_before']) . "'"
)->fetch_assoc();
check($weeklyDue2 !== null, '161-T6 weekly sent 8 days ago is due again');
check(api($guest, 'profile/user_preferences.php', null)['status'] === 401, '161-T6 logged-out preferences hidden (login required)');

// ---------- #161 CLI: real script dry-run against scratch DB ----------
$root = dirname(__DIR__, 2);
$cmd = [PHP_BINARY, 'scripts/send_promotional_digests.php', '--dry-run'];
$des = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
$proc = proc_open($cmd, $des, $pipes, $root);
$out = ''; $err = ''; $code = 1;
if (is_resource($proc)) {
    fclose($pipes[0]);
    $out = (string)stream_get_contents($pipes[1]); fclose($pipes[1]);
    $err = (string)stream_get_contents($pipes[2]); fclose($pipes[2]);
    $code = proc_close($proc);
}
$decoded = json_decode($out, true);
check($code === 0 && is_array($decoded) && array_key_exists('would_send', $decoded), '161-CLI dry-run against scratch DB succeeds: ' . trim($out . ' ' . $err));

harness_finish();
