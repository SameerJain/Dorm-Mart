<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/api_bootstrap.php';
require_once __DIR__ . '/../helpers/request.php';

init_json_endpoint('POST');

require_once __DIR__ . '/../auth/auth_handle.php';
require_once __DIR__ . '/../database/db_connect.php';
require_once __DIR__ . '/../helpers/notifications.php';
require_once __DIR__ . '/../scheduled_purchases/helpers.php';
require_once __DIR__ . '/listing_cap.php';

try {
    $userId = require_login();
    
    $conn = db();

    $input = json_request_body();

    require_csrf_token($input['csrf_token'] ?? null);

    $id = request_int($input, 'id');
    $status = is_string($input['status'] ?? null) ? $input['status'] : '';

    $valid = ['Active','Pending','Draft','Sold'];
    if ($id <= 0 || !in_array($status, $valid, true)) {
        json_response(['success' => false, 'error' => 'Invalid id or status'], 400);
    }

    // Every check below runs under locks so it still holds when the UPDATE lands:
    // the seller row (taken first, same order as product_listing.php) serializes
    // the listing cap, and the listing row serializes against a buyer
    // accepting a schedule for it at the same moment.
    $conn->begin_transaction();
    $statusCount = listing_cap_locked_count($conn, $userId, $status, $id);

    $checkStmt = $conn->prepare('SELECT sold, item_status, title, photos FROM INVENTORY WHERE product_id = ? AND seller_id = ? LIMIT 1 FOR UPDATE');
    $checkStmt->bind_param('ii', $id, $userId);
    $checkStmt->execute();
    $existing = $checkStmt->get_result()->fetch_assoc();
    $checkStmt->close();
    if (!$existing) {
        json_response(['success' => false, 'error' => 'Not found'], 404);
    }
    $soldFlag = isset($existing['sold']) ? (int)$existing['sold'] : 0;
    $statusStr = isset($existing['item_status']) ? (string)$existing['item_status'] : '';
    if ($soldFlag === 1 || $statusStr === 'Sold') {
        json_response(['success' => false, 'error' => 'Sold listings cannot be edited.'], 403);
    }
    // A draft may still lack a price, photo or description; only product_listing.php checks those.
    if ($statusStr === 'Draft' && $status !== 'Draft') {
        json_response(['success' => false, 'error' => 'Publish this draft from the edit page.'], 409);
    }
    // While a buyer holds an accepted schedule, the schedule owns the listing's
    // state: Confirm Purchase or payment marks it sold, cancelling relists it.
    // Relisting or selling it by hand here would let a second sale or a Stripe
    // payment land on an item that is already spoken for.
    if ($status !== 'Pending' && scheduled_purchase_has_active_accepted($conn, $id, 0)) {
        $action = ['Draft' => 'saving this listing as a draft', 'Active' => 'relisting this item', 'Sold' => 'marking this item as sold'][$status];
        json_response([
            'success' => false,
            'error' => "Cancel or complete the accepted scheduled purchase before {$action}."
        ], 409);
    }

    if (in_array($status, ['Active', 'Draft'], true) && $statusStr !== $status && $statusCount >= MAX_LISTINGS_PER_STATUS) {
        $action = $status === 'Draft' ? 'saving this listing as a draft' : 'activating this one';
        json_response(['success' => false, 'error' => listing_cap_error($action, $status)], 403);
    }

    $stmt = $conn->prepare(
        'UPDATE INVENTORY SET item_status = ? WHERE product_id = ? AND seller_id = ?'
        . ' AND (sold IS NULL OR sold = 0) AND (item_status IS NULL OR item_status <> \'Sold\')'
    );
    $stmt->bind_param('sii', $status, $id, $userId);  // 's'=string, 'i'=integer, all safely bound
    $stmt->execute();

    if ($stmt->affected_rows < 1) {
        json_response(['success' => false, 'error' => 'Not found'], 404);
    }

    $type = null;
    $message = null;
    $severity = 'info';
    if ($statusStr !== $status && $status === 'Pending') {
        $type = 'item_pending'; $message = $existing['title'] . ' is not currently for sale.'; $severity = 'warning';
    } elseif ($statusStr === 'Pending' && $status === 'Active') {
        $type = 'item_back_on_sale'; $message = $existing['title'] . ' is back on sale.'; $severity = 'success';
    } elseif ($statusStr !== $status && $status === 'Sold') {
        $type = 'item_sold'; $message = $existing['title'] . ' has been sold.'; $severity = 'warning';
    }
    if ($type) {
        // Toggling a listing back and forth should leave only its current state.
        notification_supersede_unread($conn, $id, ['item_pending', 'item_back_on_sale', 'item_sold']);
        notification_for_wishlist($conn, $id, [
            'type' => $type, 'title' => (string)$existing['title'], 'message' => $message,
            'image_url' => inventory_first_photo($existing['photos'] ?? null), 'severity' => $severity,
            'destination' => $status === 'Active' ? '/app/viewProduct/' . $id : null,
            'idempotency_key' => $type . '-' . $id . '-' . bin2hex(random_bytes(6)),
        ]);
    }
    if ($status === 'Sold') {
        $wishlistDelete = $conn->prepare('DELETE FROM wishlist WHERE product_id = ?');
        $wishlistDelete->bind_param('i', $id);
        $wishlistDelete->execute();
        $wishlistDelete->close();
        $resetCount = $conn->prepare('UPDATE INVENTORY SET sold = 1, wishlisted = 0, date_sold = ? WHERE product_id = ?');
        $today = campus_date();
        $resetCount->bind_param('si', $today, $id);
        $resetCount->execute();
        $resetCount->close();
    }
    $conn->commit();

    json_response(['success' => true, 'id' => $id, 'status' => $status]);
} catch (Throwable $e) {
    api_fail($e, 'set_item_status', $conn ?? null);
}

