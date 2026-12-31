<?php

declare(strict_types=1);

require_once __DIR__ . '/../auth/auth_handle.php';
require_once __DIR__ . '/../database/db_connect.php';
require_once __DIR__ . '/../helpers/api_bootstrap.php';
require_once __DIR__ . '/../helpers/request.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/../helpers/notifications.php';
require_once __DIR__ . '/../payments/helpers.php';
require_once __DIR__ . '/../payments/stripe.php';

init_json_endpoint('POST');

try {
    $userId = require_login();

    $payload = json_request_body_or_error();
    require_csrf_token($payload['csrf_token'] ?? null);

    $requestId = request_int($payload, 'request_id');

    if ($requestId <= 0) {
        json_response(['success' => false, 'error' => 'Invalid request'], 400);
    }

    $conn = db();
    $conn->begin_transaction();

    $cancelClosed = SCHEDULE_CANCEL_CLOSED_SQL;
    $selectSql = <<<SQL
        SELECT
            {$cancelClosed} AS cancel_closed,
            spr.request_id, spr.seller_user_id, spr.buyer_user_id, spr.status, spr.payment_mode,
            spr.payment_option, spr.payment_fallback_at, spr.inventory_product_id, spr.conversation_id, spr.meet_location,
            inv.title AS item_title,
            inv.photos AS item_photos
        FROM scheduled_purchase_requests spr
        INNER JOIN INVENTORY inv ON inv.product_id = spr.inventory_product_id
        WHERE spr.request_id = ?
        LIMIT 1
        FOR UPDATE
    SQL;

    $selectStmt = $conn->prepare($selectSql);
    $selectStmt->bind_param('i', $requestId);
    $selectStmt->execute();
    $res = $selectStmt->get_result();
    $row = $res ? $res->fetch_assoc() : null;
    $selectStmt->close();

    if (!$row) {
        json_response(['success' => false, 'error' => 'Request not found'], 404);
    }

    $sellerId = (int)$row['seller_user_id'];
    $buyerId = (int)$row['buyer_user_id'];
    
    if ($userId !== $sellerId && $userId !== $buyerId) {
        json_response(['success' => false, 'error' => 'Not authorized to cancel this request'], 403);
    }

    $currentStatus = (string)$row['status'];
    if ($currentStatus === 'cancelled') {
        json_response(['success' => false, 'error' => 'Request is already cancelled'], 409);
    }

    // Declined and expired requests are already closed.
    if ($currentStatus !== 'pending' && $currentStatus !== 'accepted') {
        json_response(['success' => false, 'error' => 'This request can no longer be cancelled'], 409);
    }

    // A purchase the buyer confirmed (or that auto-accepted or was paid) is closed.
    if ($currentStatus === 'accepted') {
        $confirmStatus = scheduled_purchase_settle_confirm_status($conn, $requestId);
        if (in_array($confirmStatus, ['buyer_accepted', 'auto_accepted', 'payment_completed'], true)) {
            // Keep an auto-accept that just ran.
            $conn->commit();
            json_response(['success' => false, 'error' => 'This purchase has already been completed'], 409);
        }
        if ((int)$row['cancel_closed'] === 1) {
            json_response(['success' => false, 'error' => 'The meeting time has passed, so this purchase can no longer be cancelled. The seller can close it with the Confirm Purchase form.'], 409);
        }
    }

    $intentToCancel = null;
    if (
        $currentStatus === 'accepted'
        && dm_payments_enabled()
        && ($row['payment_mode'] ?? '') !== 'mock'
        && payment_modes_for_pair($conn, $sellerId, $buyerId) !== 'mock'
        && ($row['payment_option'] ?? 'manual') === 'stripe'
        && empty($row['payment_fallback_at'])
    ) {
        $intentStmt = $conn->prepare(
            "SELECT stripe_payment_intent_id, stripe_connected_account_id, payment_mode
               FROM electronic_payments
              WHERE scheduled_request_id = ?
                AND status NOT IN ('succeeded','refund_pending','refund_failed','refunded','disputed','canceled')
              LIMIT 1
              FOR UPDATE"
        );
        $intentStmt->bind_param('i', $requestId);
        $intentStmt->execute();
        $intentToCancel = $intentStmt->get_result()->fetch_assoc() ?: null;
        $intentStmt->close();
        if (!payment_apply_fallback($conn, $row, 'schedule_cancelled')) {
            $conn->rollback();
            json_response(['success' => false, 'error' => 'A completed electronic purchase cannot be cancelled'], 409);
        }
    }

    $updateStmt = $conn->prepare('UPDATE scheduled_purchase_requests SET status = ?, canceled_by_user_id = ? WHERE request_id = ? LIMIT 1');
    $status = 'cancelled';
    $updateStmt->bind_param('sii', $status, $userId, $requestId);
    $updateStmt->execute();
    $updateStmt->close();
    notification_cancel_schedule($conn, $requestId);

    // Void a Confirm Purchase form still waiting on the buyer, as account
    // deletion does. Left pending, the buyer could accept it (or it would
    // auto-accept) and mark the relisted item sold.
    $voidConfirm = $conn->prepare(
        "UPDATE confirm_purchase_requests SET status = 'seller_cancelled'
          WHERE scheduled_request_id = ? AND status = 'pending'"
    );
    $voidConfirm->bind_param('i', $requestId);
    $voidConfirm->execute();
    $voidConfirm->close();
    notification_clear_prompt($conn, $requestId, 'confirm_request');
    
    // The listing goes back on sale unless another accepted purchase still holds it.
    $inventoryProductId = (int)$row['inventory_product_id'];
    scheduled_purchase_release_listing($conn, $inventoryProductId, $requestId, 'cancel');
    
    // Tell whoever did not cancel, so nobody travels to a meetup that is off.
    notification_clear_prompt($conn, $requestId, 'schedule_request');
    if (in_array($currentStatus, ['pending', 'accepted'], true)) {
        $cancelledConvId = (int)($row['conversation_id'] ?? 0);
        notification_insert($conn, [
            'recipient_user_id' => $userId === $sellerId ? $buyerId : $sellerId,
            'type' => 'schedule_cancelled',
            'product_id' => $inventoryProductId > 0 ? $inventoryProductId : null,
            'scheduled_request_id' => $requestId,
            'title' => (string)($row['item_title'] ?? 'Scheduled purchase'),
            'message' => scheduled_purchase_user_display_name($conn, $userId)
                . ' cancelled the scheduled meetup at ' . $row['meet_location'] . '.',
            'image_url' => inventory_first_photo($row['item_photos'] ?? null),
            'severity' => 'urgent',
            'destination' => $cancelledConvId > 0 ? '/app/chat?conv=' . $cancelledConvId : '/app/seller-dashboard/ongoing-purchases',
            'idempotency_key' => 'schedule-cancelled-' . $requestId,
        ]);
    }

    $conversationId = isset($row['conversation_id']) ? (int)$row['conversation_id'] : 0;
    if ($conversationId > 0) {
        $cancellerDisplayName = scheduled_purchase_user_display_name($conn, $userId);
        $messageContent = $cancellerDisplayName . ' has cancelled the scheduled purchase.';

        $convRow = scheduled_purchase_conversation_participants($conn, $conversationId);
        if ($convRow) {
            $msgSenderId = $userId;
            $msgReceiverId = ($convRow['user1_id'] == $userId) ? (int)$convRow['user2_id'] : (int)$convRow['user1_id'];

            chat_insert_system_message($conn, $conversationId, $msgSenderId, $msgReceiverId, $messageContent, [
                'type' => 'schedule_cancelled',
                'request_id' => $requestId,
            ]);
        }
    }

    $response = [
        'success' => true,
        'data' => [
            'request_id' => $requestId,
            'status' => 'cancelled',
        ],
    ];

    $conn->commit();

    if ($intentToCancel) {
        try {
            $stripe = payment_stripe_client((string)$intentToCancel['payment_mode']);
            $intent = $stripe->paymentIntents->retrieve(
                (string)$intentToCancel['stripe_payment_intent_id'],
                [],
                payment_stripe_request_options((string)$intentToCancel['stripe_connected_account_id'])
            );
            if (in_array((string)$intent->status, ['requires_payment_method','requires_confirmation','requires_action','processing'], true)) {
                $stripe->paymentIntents->cancel(
                    (string)$intent->id,
                    [],
                    payment_stripe_request_options(
                        (string)$intentToCancel['stripe_connected_account_id'],
                        'dorm-mart-cancel-schedule-' . $requestId
                    )
                );
            }
        } catch (Throwable $e) {
            error_log('scheduled-purchase Stripe cancellation error: ' . $e->getMessage());
        }
    }

    json_response($response);
} catch (Throwable $e) {
    if (isset($conn) && $conn instanceof mysqli) { try { $conn->rollback(); } catch (Throwable $_) {} }
    error_log('scheduled-purchase cancel error: ' . $e->getMessage());
    json_response(['success' => false, 'error' => 'Internal server error'], 500);
}
