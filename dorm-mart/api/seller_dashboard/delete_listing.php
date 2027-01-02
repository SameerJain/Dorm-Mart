<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/api_bootstrap.php';
require_once __DIR__ . '/../helpers/request.php';

init_json_endpoint('POST');

require_once __DIR__ . '/../auth/auth_handle.php';
require_once __DIR__ . '/../database/db_connect.php';
require_once __DIR__ . '/../helpers/listing_reports.php';
require_once __DIR__ . '/../helpers/image_upload.php';
require_once __DIR__ . '/../scheduled_purchases/helpers.php';

try {
    $userId = require_login();
    
    $conn = db();

    $input = json_request_body();
    
    require_csrf_token($input['csrf_token'] ?? null);
    
    $id = request_int($input, 'id');
    if ($id <= 0) {
        json_response(['success' => false, 'error' => 'Invalid id'], 400);
    }

    $conn->begin_transaction();
    // Schedules before the listing, the order cancel.php locks them in. A sale past
    // its 24-hour deadline completes here, so the sold check below refuses the delete.
    $heldStmt = $conn->prepare("SELECT request_id, status FROM scheduled_purchase_requests WHERE inventory_product_id = ? AND seller_user_id = ? AND status IN ('pending', 'accepted') FOR UPDATE");
    $heldStmt->bind_param('ii', $id, $userId);
    $heldStmt->execute();
    $held = $heldStmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $heldStmt->close();
    foreach ($held as $schedule) {
        if ($schedule['status'] === 'accepted') scheduled_purchase_settle_confirm_status($conn, (int)$schedule['request_id']);
    }

    // Locked so a sale completing right now cannot slip between check and delete.
    $itemStmt = $conn->prepare('SELECT title, photos, sold, item_status FROM INVENTORY WHERE product_id = ? AND seller_id = ? LIMIT 1 FOR UPDATE');
    $itemStmt->bind_param('ii', $id, $userId);
    $itemStmt->execute();
    $item = $itemStmt->get_result()->fetch_assoc();
    $itemStmt->close();
    if (!$item) json_response(['success' => false, 'error' => 'Not found'], 404);
    // The buyer's receipt and review are keyed to this row.
    if ((int)$item['sold'] === 1 || $item['item_status'] === 'Sold') {
        // Keep an auto-accept that just ran.
        $conn->commit();
        json_response(['success' => false, 'error' => 'Sold listings cannot be deleted.'], 409);
    }
    if (!listing_delete($conn, $id, $userId, $item, 'The item has been removed. This chat has been closed.')) {
        json_response(['success' => false, 'error' => 'Not found'], 404);
    }

    $conn->commit();

    // The row is gone, so the files it referenced are unreachable: drop the
    // ones this seller uploaded. Deleting after the commit means a rolled-back
    // delete never leaves a live listing pointing at missing media.
    delete_owned_listing_media(listing_media_urls($item['photos'] ?? null), $userId);

    json_response(['success' => true, 'id' => $id]);
} catch (Throwable $e) {
    if (isset($conn) && $conn instanceof mysqli) { try { $conn->rollback(); } catch (Throwable $_) {} }
    error_log('delete_listing error: ' . $e->getMessage());
    json_response(['success' => false, 'error' => 'Internal server error'], 500);
}

