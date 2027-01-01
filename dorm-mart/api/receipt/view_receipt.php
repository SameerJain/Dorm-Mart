<?php

declare(strict_types=1);

require_once __DIR__ . '/../helpers/api_bootstrap.php';
require_once __DIR__ . '/../auth/auth_handle.php';
require_once __DIR__ . '/../database/db_connect.php';
require_once __DIR__ . '/../confirm_purchases/helpers.php';
require_once __DIR__ . '/../helpers/inventory.php';
require_once __DIR__ . '/../helpers/request.php';

init_json_endpoint('GET');

try {
    auth_boot_session();
    $userId = require_login();

    $productValue = $_GET['product_id'] ?? ($_GET['id'] ?? null);
    $confirmValue = $_GET['confirm_request_id'] ?? ($_GET['confirm_id'] ?? null);
    $productId = $productValue === null ? 0 : strict_integer_value($productValue);
    $confirmRequestId = $confirmValue === null ? 0 : strict_integer_value($confirmValue);

    if ($productId === null || $confirmRequestId === null || ($productId <= 0 && $confirmRequestId <= 0)) {
        json_response(['success' => false, 'error' => 'product_id or confirm_request_id is required','product_id' => $productId, 'confirm_request_id' => $confirmRequestId], 400);
    }

    $conn = db();

    [$confirmRow, $resolvedProductId, $isAuthorized] = fetch_confirm_row($conn, $userId, $productId, $confirmRequestId);
    // Return 404 for both missing and unauthorized rows so one logged-in user
    // cannot probe which confirm_request_ids exist for other users.
    if (!$confirmRow || !$isAuthorized) {
        json_response(['success' => false, 'error' => 'Receipt not found for this listing','product_id' => $productId, 'confirm_request_id' => $confirmRequestId], 404);
    }

    $scheduledRow = fetch_scheduled_request($conn, (int)$confirmRow['scheduled_request_id']);
    if (!$scheduledRow) {
        json_response(['success' => false, 'error' => 'Scheduled purchase details not found'], 500);
    }

    // Auto-finalize manual confirmation only after the payment path is manual or has irreversibly fallen back.
    if (($scheduledRow['payment_option'] ?? 'manual') !== 'stripe' || !empty($scheduledRow['payment_fallback_at'])) {
        $conn->begin_transaction();
        $lock = $conn->prepare(
            'SELECT confirm_request_id, scheduled_request_id, inventory_product_id, seller_user_id, buyer_user_id,
                    status, expires_at, final_price, buyer_response_at, auto_processed_at, updated_at, created_at,
                    completion_source, electronic_payment_id, seller_notes, failure_reason, failure_reason_notes, payload_snapshot
               FROM confirm_purchase_requests WHERE confirm_request_id = ? LIMIT 1 FOR UPDATE'
        );
        $confirmId = (int)$confirmRow['confirm_request_id'];
        $lock->bind_param('i', $confirmId);
        $lock->execute();
        $confirmRow = $lock->get_result()->fetch_assoc() ?: $confirmRow;
        $lock->close();
        $confirmRow = auto_finalize_confirm_request($conn, $confirmRow);
        $conn->commit();
    }

    $productPayload = fetch_product_payload($conn, $resolvedProductId);
    if (!$productPayload) {
        json_response(['success' => false, 'error' => 'Product not found for this receipt'], 404);
    }

    $snapshot = get_confirm_snapshot($confirmRow);
    $finalPrice = resolve_confirm_final_price($conn, $confirmRow, $snapshot);
    if ($finalPrice === null && $confirmRow['final_price'] !== null) {
        $finalPrice = (float)$confirmRow['final_price'];
    }

    $receiptPayload = build_receipt_payload($confirmRow, $scheduledRow, $snapshot, $finalPrice);

    json_response([
        'success' => true,
        'data' => [
            'product' => $productPayload,
            'receipt' => $receiptPayload,
        ],
    ], 200, JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    if (isset($conn) && $conn instanceof mysqli) {
        try { $conn->rollback(); } catch (Throwable $ignored) {}
    }
    error_log('view_receipt error: ' . $e->getMessage());
    json_response(['success' => false, 'error' => 'Internal server error'], 500);
}

/**
 * The confirm row this receipt shows.
 *
 * With only a product id, picks the newest request the viewer took part in: a
 * listing can have several (an unsuccessful exchange, then another buyer).
 *
 * @return array{0: ?array, 1: int, 2: bool} The row, resolved product id, and whether the viewer is a party to it.
 */
function fetch_confirm_row(mysqli $conn, int $userId, int $productId, int $confirmId): array
{
    $confirmSelect = 'SELECT cpr.confirm_request_id, cpr.scheduled_request_id, cpr.inventory_product_id,
                  cpr.seller_user_id, cpr.buyer_user_id, cpr.status, cpr.final_price, cpr.buyer_response_at,
                  cpr.auto_processed_at, cpr.updated_at, cpr.created_at, cpr.completion_source, cpr.seller_notes,
                  cpr.failure_reason, cpr.failure_reason_notes, cpr.payload_snapshot, cpr.expires_at,
                  ep.status AS payment_status, ep.payment_mode, ep.amount_cents AS payment_amount_cents,
                  ep.electronic_payment_id, ep.stripe_refund_id, ep.refunded_at, ep.dispute_status
             FROM confirm_purchase_requests cpr
             LEFT JOIN electronic_payments ep ON ep.electronic_payment_id = cpr.electronic_payment_id';

    if ($confirmId > 0) {
        $sql = $confirmSelect . ' WHERE cpr.confirm_request_id = ?';
        $params = [$confirmId];
        $types = 'i';
        if ($productId > 0) {
            $sql .= ' AND cpr.inventory_product_id = ?';
            $params[] = $productId;
            $types .= 'i';
        }
        $sql .= ' LIMIT 1';
        $stmt = $conn->prepare($sql);
        $stmt->bind_param($types, ...$params);
    } else {
        if ($productId <= 0) {
            throw new InvalidArgumentException('product_id is required when confirm_request_id is not provided');
        }
        $stmt = $conn->prepare($confirmSelect . '
                                WHERE cpr.inventory_product_id = ?
                                  AND (cpr.buyer_user_id = ? OR cpr.seller_user_id = ?)
                                ORDER BY cpr.confirm_request_id DESC LIMIT 1');
        $stmt->bind_param('iii', $productId, $userId, $userId);
    }

    $stmt->execute();
    $res = $stmt->get_result();
    $row = $res ? $res->fetch_assoc() : null;
    $stmt->close();

    $resolvedProductId = $row ? (int)$row['inventory_product_id'] : $productId;
    $isAuthorized = false;
    if ($row) {
        $isAuthorized = ((int)$row['seller_user_id'] === $userId) || ((int)$row['buyer_user_id'] === $userId);
    }

    return [$row, $resolvedProductId, $isAuthorized];
}

function fetch_scheduled_request(mysqli $conn, int $requestId): ?array
{
    $sql = '
        SELECT spr.payment_option, spr.payment_fallback_at, spr.meeting_at, spr.meet_location,
               spr.negotiated_price, spr.is_trade, spr.trade_item_description, spr.description,
               buyer.first_name AS buyer_first, buyer.last_name AS buyer_last,
               seller.first_name AS seller_first, seller.last_name AS seller_last
        FROM scheduled_purchase_requests spr
        LEFT JOIN user_accounts buyer ON buyer.user_id = spr.buyer_user_id
        LEFT JOIN user_accounts seller ON seller.user_id = spr.seller_user_id
        WHERE spr.request_id = ?
        LIMIT 1
    ';
    $stmt = $conn->prepare($sql);
    $stmt->bind_param('i', $requestId);
    $stmt->execute();
    $res = $stmt->get_result();
    $row = $res ? $res->fetch_assoc() : null;
    $stmt->close();
    return $row ?: null;
}

function fetch_product_payload(mysqli $conn, int $productId): ?array
{
    $sql = "
        SELECT 
            i.product_id,
            i.title,
            i.categories,
            i.item_location,
            i.item_condition,
            i.description,
            i.photos,
            i.listing_price,
            i.trades,
            i.price_nego,
            i.date_listed,
            i.seller_id,
            i.sold,
            i.final_price,
            i.date_sold,
            i.sold_to,
            ua.first_name,
            ua.last_name,
            ua.email
        FROM INVENTORY AS i
        LEFT JOIN user_accounts AS ua ON i.seller_id = ua.user_id
        WHERE i.product_id = ?
        LIMIT 1
    ";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param('i', $productId);
    $stmt->execute();
    $res = $stmt->get_result();
    $row = $res ? $res->fetch_assoc() : null;
    $stmt->close();

    if (!$row) {
        return null;
    }

    $fallback = isset($row['seller_id']) ? 'Seller #' . $row['seller_id'] : 'Unknown Seller';
    return inventory_product_payload($row, $fallback, false);
}

function build_receipt_payload(array $confirmRow, array $scheduledRow, array $snapshot, ?float $finalPrice): array
{
    $meetingAt = $scheduledRow['meeting_at'] ?? ($snapshot['meeting_at'] ?? null);
    $meetLocation = $scheduledRow['meet_location']
        ?? ($snapshot['meet_location'] ?? ($snapshot['snapshot_meet_location'] ?? null));

    $purchaseDateIso = format_datetime_value(
        $confirmRow['buyer_response_at']
        ?? $confirmRow['auto_processed_at']
        ?? $confirmRow['updated_at']
        ?? $confirmRow['created_at']
        ?? $meetingAt
        ?? null
    );

    $sellerName = format_display_name($scheduledRow['seller_first'] ?? '', $scheduledRow['seller_last'] ?? '', 'Seller #' . $confirmRow['seller_user_id']);
    $buyerName = format_display_name($scheduledRow['buyer_first'] ?? '', $scheduledRow['buyer_last'] ?? '', 'Buyer #' . $confirmRow['buyer_user_id']);

    $negotiatedPrice = $scheduledRow['negotiated_price'] ?? ($snapshot['negotiated_price'] ?? null);
    $isTrade = isset($scheduledRow['is_trade']) ? (bool)$scheduledRow['is_trade'] : (isset($snapshot['is_trade']) ? (bool)$snapshot['is_trade'] : null);
    return [
        'receipt_id' => (int)$confirmRow['confirm_request_id'],
        'inventory_product_id' => (int)$confirmRow['inventory_product_id'],
        'status' => $confirmRow['status'] ?? '',
        'completion_source' => $confirmRow['completion_source'] ?? 'manual',
        'electronic_payment_id' => isset($confirmRow['electronic_payment_id']) ? (int)$confirmRow['electronic_payment_id'] : null,
        'payment_status' => $confirmRow['payment_status'] ?? null,
        'payment_mode' => $confirmRow['payment_mode'] ?? null,
        'payment_amount_cents' => isset($confirmRow['payment_amount_cents']) ? (int)$confirmRow['payment_amount_cents'] : null,
        'stripe_refund_id' => $confirmRow['stripe_refund_id'] ?? null,
        'refunded_at' => format_datetime_value($confirmRow['refunded_at'] ?? null),
        'dispute_status' => $confirmRow['dispute_status'] ?? null,
        'final_price' => $finalPrice,
        'seller_notes' => $confirmRow['seller_notes'] ?? '',
        'failure_reason' => $confirmRow['failure_reason'] ?? '',
        'failure_reason_notes' => $confirmRow['failure_reason_notes'] ?? '',
        'purchase_date' => $purchaseDateIso,
        'meet_location' => $meetLocation ?? '',
        'negotiated_price' => coerce_float($negotiatedPrice),
        'trade_item_description' => $scheduledRow['trade_item_description'] ?? ($snapshot['trade_item_description'] ?? ''),
        'is_trade' => $isTrade,
        'comments' => $scheduledRow['description'] ?? '',
        'buyer_notes' => null,
        'buyer_user_id' => (int)$confirmRow['buyer_user_id'],
        'seller_user_id' => (int)$confirmRow['seller_user_id'],
        'buyer_name' => $buyerName,
        'seller_name' => $sellerName,
        'snapshot' => $snapshot,
    ];
}

function format_datetime_value($value): ?string
{
    if ($value === null || $value === '') {
        return null;
    }
    if ($value instanceof DateTimeInterface) {
        return $value->format(DateTime::ATOM);
    }
    if (is_numeric($value)) {
        $dt = new DateTime('@' . (int)$value);
        $dt->setTimezone(new DateTimeZone('UTC'));
        return $dt->format(DateTime::ATOM);
    }
    $dt = DateTime::createFromFormat('Y-m-d H:i:s', (string)$value, new DateTimeZone('UTC'));
    if (!$dt) {
        $dt = date_create((string)$value);
    }
    return $dt ? $dt->format(DateTime::ATOM) : null;
}

function coerce_float($value): ?float
{
    if ($value === null || $value === '') {
        return null;
    }
    if (is_numeric($value)) {
        return (float)$value;
    }
    return null;
}

function format_display_name($first, $last, $fallback): string
{
    $first = trim((string)$first);
    $last = trim((string)$last);
    $name = trim($first . ' ' . $last);
    if ($name !== '') {
        return $name;
    }
    return $fallback;
}
