<?php

declare(strict_types=1);

require_once __DIR__ . '/../auth/auth_handle.php';
require_once __DIR__ . '/../database/db_connect.php';
require_once __DIR__ . '/../helpers/api_bootstrap.php';
require_once __DIR__ . '/../helpers/request.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/stripe.php';

init_json_endpoint('POST');

try {
    $sellerId = require_login();
    $payload = json_request_body_or_error();
    require_csrf_token($payload['csrf_token'] ?? null);
    payment_enforce_rate_limit($sellerId);
    $paymentId = request_int($payload, 'electronic_payment_id');
    $relist = strict_boolean_value($payload['relist'] ?? false);
    if ($paymentId <= 0 || $relist === null) {
        json_response(['success' => false, 'error' => 'Invalid refund request'], 400);
    }

    $conn = db();
    $conn->begin_transaction();
    $stmt = $conn->prepare('SELECT seller_user_id, payment_mode, buyer_user_id, status, stripe_refund_id, refund_relist,
                                   stripe_payment_intent_id, scheduled_request_id, stripe_connected_account_id
        FROM electronic_payments WHERE electronic_payment_id = ? LIMIT 1 FOR UPDATE');
    $stmt->bind_param('i', $paymentId);
    $stmt->execute();
    $payment = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$payment || (int)$payment['seller_user_id'] !== $sellerId) {
        $conn->rollback();
        json_response(['success' => false, 'error' => 'Payment not found'], 404);
    }
    $mode = (string)$payment['payment_mode'];
    $currentMode = payment_modes_for_pair($conn, $sellerId, (int)$payment['buyer_user_id']);
    $seller = payment_user($conn, $sellerId);
    if ($mode !== 'mock' && ($currentMode === 'mock' || payment_is_mock_user($seller))) {
        $conn->rollback();
        json_response(['success' => false, 'error' => 'Payment mode does not match these accounts'], 409);
    }
    $stripe = null;
    if ($mode !== 'mock') {
        if (!dm_payments_enabled() || !payment_stripe_configured($mode)) {
            $conn->rollback();
            json_response(['success' => false, 'error' => 'Real payments are not configured'], 503);
        }
        payment_require_https_for_live($mode);
        $stripe = payment_stripe_client($mode);
    }
    if (($payment['status'] ?? '') === 'refunded') {
        $conn->rollback();
        json_response(['success' => false, 'error' => 'This payment has already been refunded'], 409);
    }
    if (($payment['status'] ?? '') === 'refund_pending' && !empty($payment['stripe_refund_id'])) {
        $conn->commit();
        json_response(['success' => true, 'data' => ['status' => 'refund_pending']]);
    }
    if (!payment_refund_needs_request((string)$payment['status'], $payment['stripe_refund_id'] ?? null)) {
        $conn->rollback();
        json_response(['success' => false, 'error' => 'This payment cannot be refunded'], 409);
    }
    if (($payment['status'] ?? '') === 'refund_pending') {
        $relist = (int)($payment['refund_relist'] ?? 0) === 1;
    }

    $relistInt = $relist ? 1 : 0;
    if (($payment['status'] ?? '') === 'succeeded') {
        $reserve = $conn->prepare(
            "UPDATE electronic_payments
                SET status = 'refund_pending', refund_requested_at = NOW(), refund_relist = ?,
                    refund_reason = 'seller_requested', last_error_code = NULL
              WHERE electronic_payment_id = ? AND status = 'succeeded'"
        );
        $reserve->bind_param('ii', $relistInt, $paymentId);
        $reserve->execute();
        if ($reserve->affected_rows !== 1) {
            $reserve->close();
            $conn->rollback();
            json_response(['success' => false, 'error' => 'This payment is already being refunded'], 409);
        }
        $reserve->close();
    }
    if ($mode === 'mock') {
        payment_finalize_refund_transaction($conn, $paymentId, 'mock_refund_' . $paymentId);
        $conn->commit();
        json_response(['success' => true, 'data' => ['status' => 'refunded', 'is_mock' => true]]);
    }
    $conn->commit();
    $refund = $stripe->refunds->create([
        'payment_intent' => (string)$payment['stripe_payment_intent_id'],
        'reason' => 'requested_by_customer',
        'metadata' => [
            'electronic_payment_id' => (string)$paymentId,
            'scheduled_request_id' => (string)$payment['scheduled_request_id'],
            'relist' => $relist ? '1' : '0',
        ],
    ], payment_stripe_request_options(
        (string)$payment['stripe_connected_account_id'],
        'dorm-mart-refund-' . $mode . '-' . $paymentId
    ));

    $refundId = (string)$refund->id;
    $refundStatus = (string)$refund->status;
    $conn->begin_transaction();
    $update = $conn->prepare(
        "UPDATE electronic_payments
            SET stripe_refund_id = ?, last_error_code = NULL
          WHERE electronic_payment_id = ? AND status = 'refund_pending'"
    );
    $update->bind_param('si', $refundId, $paymentId);
    $update->execute();
    $update->close();
    if ($refundStatus === 'succeeded') {
        payment_finalize_refund_transaction($conn, $paymentId, $refundId);
        $localStatus = 'refunded';
    } elseif (in_array($refundStatus, ['failed', 'canceled'], true)) {
        $failureReason = (string)($refund->failure_reason ?? $refundStatus);
        $failed = $conn->prepare(
            "UPDATE electronic_payments
                SET status = 'refund_failed', stripe_refund_id = ?, last_error_code = ?
              WHERE electronic_payment_id = ? AND status <> 'refunded'"
        );
        $failed->bind_param('ssi', $refundId, $failureReason, $paymentId);
        $failed->execute();
        $failed->close();
        $localStatus = 'refund_failed';
    } else {
        $localStatus = 'refund_pending';
    }
    $conn->commit();

    json_response(['success' => true, 'data' => ['status' => $localStatus]]);
} catch (Throwable $e) {
    if (isset($conn)) {
        try { $conn->rollback(); } catch (Throwable $ignored) {}
    }
    error_log('payment refund error: ' . $e->getMessage());
    json_response(['success' => false, 'error' => 'Unable to issue the refund'], 500);
}
