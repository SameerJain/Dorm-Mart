<?php

declare(strict_types=1);

require_once __DIR__ . '/../database/db_connect.php';
require_once __DIR__ . '/../confirm_purchases/helpers.php';
require_once __DIR__ . '/../config/app_config.php';
require_once __DIR__ . '/../database/protect_test_accounts.php';
require_once __DIR__ . '/../security/rate_limit.php';

const PAYMENT_WINDOW_SECONDS = 1800;
const PAYMENT_MIN_AMOUNT_CENTS = 50;
const PAYMENT_MAX_AMOUNT_CENTS = 999999;

// Flood cap shared by the endpoints that start, complete, or refund a payment or
// change a Stripe connection. Far above normal use; status polling is not counted.
const PAYMENT_ACTION_MAX_PER_WINDOW = 30;
const PAYMENT_ACTION_WINDOW_MINUTES = 10;
const PAYMENT_ACTION_LOCKOUT_MINUTES = 2;

function payment_enforce_rate_limit(int $userId): void
{
    $limit = consume_rate_limit(
        scoped_rate_limit_key('payment_action', $userId),
        PAYMENT_ACTION_MAX_PER_WINDOW,
        PAYMENT_ACTION_WINDOW_MINUTES,
        PAYMENT_ACTION_LOCKOUT_MINUTES
    );
    if (!$limit['blocked']) return;
    json_response([
        'success' => false,
        'error' => rate_limit_retry_message('Too many payment requests.', (int)$limit['retry_after_seconds']),
    ], 429);
}

function payment_amount_cents_from_value(mixed $value): ?int
{
    if (!is_string($value) && !is_int($value) && !is_float($value)) return null;
    $text = trim((string)$value);
    if (!preg_match('/^(?:\d{1,4})(?:\.\d{1,2})?$/', $text)) return null;
    [$whole, $fraction] = array_pad(explode('.', $text, 2), 2, '');
    $cents = ((int)$whole * 100) + (int)str_pad($fraction, 2, '0');
    return $cents >= PAYMENT_MIN_AMOUNT_CENTS && $cents <= PAYMENT_MAX_AMOUNT_CENTS
        ? $cents
        : null;
}

function payment_mode_for_protected(bool $isProtected): string
{
    return $isProtected ? 'mock' : 'live';
}

function payment_is_mock_user(array $user): bool
{
    if (dm_payments_demo_mode() || (int)$user['is_protected'] === 1) return true;
    static $seedEmails = null;
    $seedEmails ??= array_fill_keys(seed_account_emails(), true);
    return isset($seedEmails[strtolower(trim((string)$user['email']))]);
}

function payment_user_mode(array $user): string
{
    return payment_mode_for_protected(payment_is_mock_user($user));
}

function payment_user(mysqli $conn, int $userId): ?array
{
    $stmt = $conn->prepare(
        'SELECT user_id, first_name, last_name, email, is_protected
           FROM user_accounts
          WHERE user_id = ?
          LIMIT 1'
    );
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row ?: null;
}

function payment_account(mysqli $conn, int $userId, string $mode, bool $forUpdate = false): ?array
{
    if (!dm_payments_enabled()) return null;

    $sql = 'SELECT payment_account_id, stripe_account_id, details_submitted, charges_enabled, payouts_enabled, disconnected_at
        FROM connected_payment_accounts WHERE user_id = ? AND payment_mode = ? LIMIT 1';
    if ($forUpdate) $sql .= ' FOR UPDATE';
    $stmt = $conn->prepare($sql);
    $stmt->bind_param('is', $userId, $mode);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row ?: null;
}

function payment_account_ready(?array $account): bool
{
    return $account !== null
        && empty($account['disconnected_at'])
        && (int)($account['charges_enabled'] ?? 0) === 1
        && (int)($account['payouts_enabled'] ?? 0) === 1;
}

function payment_normalize_stripe_account(array $stripeAccount): array
{
    if (isset($stripeAccount['configuration']['merchant'])) {
        $merchant = $stripeAccount['configuration']['merchant'];
        $requirements = $stripeAccount['requirements']['entries'] ?? [];
        return [
            'id' => (string)($stripeAccount['id'] ?? ''),
            'details_submitted' => is_array($requirements) && $requirements === [],
            'charges_enabled' => ($merchant['capabilities']['card_payments']['status'] ?? '') === 'active',
            'payouts_enabled' => ($merchant['capabilities']['stripe_balance']['payouts']['status'] ?? '') === 'active',
        ];
    }

    return $stripeAccount;
}

function payment_upsert_account(mysqli $conn, int $userId, string $mode, array $stripeAccount): array
{
    $stripeAccount = payment_normalize_stripe_account($stripeAccount);
    $stripeId = (string)($stripeAccount['id'] ?? '');
    if ($stripeId === '') throw new InvalidArgumentException('Stripe account id is required');
    $detailsSubmitted = !empty($stripeAccount['details_submitted']) ? 1 : 0;
    $chargesEnabled = !empty($stripeAccount['charges_enabled']) ? 1 : 0;
    $payoutsEnabled = !empty($stripeAccount['payouts_enabled']) ? 1 : 0;

    $stmt = $conn->prepare(
        'INSERT INTO connected_payment_accounts
            (user_id, payment_mode, stripe_account_id, details_submitted, charges_enabled, payouts_enabled, disconnected_at, last_synced_at)
         VALUES (?, ?, ?, ?, ?, ?, NULL, NOW())
         ON DUPLICATE KEY UPDATE
            stripe_account_id = VALUES(stripe_account_id),
            details_submitted = VALUES(details_submitted),
            charges_enabled = VALUES(charges_enabled),
            payouts_enabled = VALUES(payouts_enabled),
            disconnected_at = NULL,
            last_synced_at = NOW()'
    );
    $stmt->bind_param('issiii', $userId, $mode, $stripeId, $detailsSubmitted, $chargesEnabled, $payoutsEnabled);
    $stmt->execute();
    $stmt->close();

    return payment_account($conn, $userId, $mode) ?? [];
}

function payment_modes_for_pair(mysqli $conn, int $sellerId, int $buyerId): ?string
{
    $stmt = $conn->prepare('SELECT user_id, email, is_protected FROM user_accounts WHERE user_id IN (?, ?)');
    $stmt->bind_param('ii', $sellerId, $buyerId);
    $stmt->execute();
    $result = $stmt->get_result();
    $protected = [];
    while ($row = $result->fetch_assoc()) {
        $protected[(int)$row['user_id']] = payment_is_mock_user($row);
    }
    $stmt->close();
    if (!array_key_exists($sellerId, $protected) || !array_key_exists($buyerId, $protected)) return null;
    return payment_mode_for_protected($protected[$sellerId] || $protected[$buyerId]);
}

function payment_stripe_configured(string $mode): bool
{
    if (!in_array($mode, ['test', 'live'], true)) return false;
    return dm_stripe_secret_key($mode) !== ''
        && dm_stripe_publishable_key($mode) !== ''
        && dm_stripe_webhook_secret($mode) !== ''
        && dm_stripe_account_webhook_secret($mode) !== ''
        && dm_stripe_payment_method_configuration($mode) !== '';
}

function payment_schedule_eligibility(mysqli $conn, int $sellerId, int $buyerId): array
{
    $mode = payment_modes_for_pair($conn, $sellerId, $buyerId);
    if ($mode === 'mock') {
        return ['eligible' => true, 'mode' => 'mock', 'reason' => null];
    }
    if (!dm_payments_enabled()) {
        return ['eligible' => false, 'mode' => null, 'reason' => 'Built-in payment is not enabled yet.'];
    }
    if ($mode === null) {
        return ['eligible' => false, 'mode' => null, 'reason' => 'The buyer or seller is unavailable.'];
    }
    if (!payment_stripe_configured($mode)) {
        return ['eligible' => false, 'mode' => $mode, 'reason' => 'Stripe is not fully configured for this environment.'];
    }
    $account = payment_account($conn, $sellerId, $mode);
    if (!payment_account_ready($account)) {
        return ['eligible' => false, 'mode' => $mode, 'reason' => 'Connect Stripe in Settings before offering built-in payment.'];
    }
    return ['eligible' => true, 'mode' => $mode, 'reason' => null, 'account' => $account];
}

function payment_schedule(mysqli $conn, int $requestId, bool $forUpdate = false): ?array
{
    $enabled = dm_payments_enabled();
    $accountFields = $enabled ? ', cpa.payment_account_id, cpa.stripe_account_id' : '';
    $accountJoin = $enabled ? 'LEFT JOIN connected_payment_accounts cpa
        ON cpa.user_id = spr.seller_user_id AND cpa.payment_mode = spr.payment_mode' : '';
    $sql = "SELECT spr.request_id, spr.inventory_product_id, spr.seller_user_id, spr.buyer_user_id,
                   spr.status, spr.conversation_id, spr.meeting_at, spr.payment_mode, spr.payment_option,
                   spr.payment_fallback_at, spr.payment_fallback_reason, spr.payment_amount_cents,
                   inv.title AS item_title, inv.sold, seller.is_protected AS seller_is_protected,
                   buyer.is_protected AS buyer_is_protected, seller.email AS seller_email, buyer.email AS buyer_email
                   $accountFields
              FROM scheduled_purchase_requests spr
              INNER JOIN INVENTORY inv ON inv.product_id = spr.inventory_product_id
              INNER JOIN user_accounts seller ON seller.user_id = spr.seller_user_id
              INNER JOIN user_accounts buyer ON buyer.user_id = spr.buyer_user_id
              $accountJoin
             WHERE spr.request_id = ? LIMIT 1";
    if ($forUpdate) $sql .= ' FOR UPDATE';
    $stmt = $conn->prepare($sql);
    $stmt->bind_param('i', $requestId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row ?: null;
}

/** True when either party of a payment_schedule() row pays with mock transactions. */
function payment_schedule_uses_mock(array $schedule): bool
{
    foreach (['seller', 'buyer'] as $party) {
        if (payment_is_mock_user([
            'is_protected' => $schedule[$party . '_is_protected'] ?? 0,
            'email' => $schedule[$party . '_email'] ?? '',
        ])) return true;
    }
    return false;
}

function payment_window(array $schedule): array
{
    $start = DateTimeImmutable::createFromFormat(
        'Y-m-d H:i:s',
        (string)($schedule['meeting_at'] ?? ''),
        new DateTimeZone('UTC')
    );
    if (!$start) throw new RuntimeException('Scheduled purchase has an invalid meeting time');
    return [$start, $start->modify('+' . PAYMENT_WINDOW_SECONDS . ' seconds')];
}

function payment_window_state(array $schedule, ?DateTimeImmutable $now = null): string
{
    [$start, $end] = payment_window($schedule);
    $now ??= new DateTimeImmutable('now', new DateTimeZone('UTC'));
    if ($now < $start) return 'upcoming';
    if ($now >= $end) return 'expired';
    return 'open';
}

function payment_mock_schedule_error(array $schedule): ?string
{
    if (($schedule['payment_mode'] ?? '') !== 'mock' || !payment_schedule_uses_mock($schedule)) {
        return 'This purchase is not a demo transaction';
    }
    if (($schedule['status'] ?? '') !== 'accepted') return 'Scheduled purchase is not accepted';
    if (($schedule['payment_option'] ?? '') !== 'stripe' || !empty($schedule['payment_fallback_at'])) {
        return 'Built-in payment is unavailable for this purchase';
    }
    if ((int)($schedule['sold'] ?? 0) === 1) return 'This item has already been sold';
    if (payment_window_state($schedule) !== 'open') return 'The Payment Window is not open';
    $amount = (int)($schedule['payment_amount_cents'] ?? 0);
    if ($amount < PAYMENT_MIN_AMOUNT_CENTS || $amount > PAYMENT_MAX_AMOUNT_CENTS) return 'Scheduled payment amount is invalid';
    return null;
}

function payment_datetime_atom(DateTime|DateTimeImmutable $value): string
{
    return $value->setTimezone(new DateTimeZone('UTC'))->format(DateTime::ATOM);
}

function payment_amount_string(int $amountCents): string
{
    return number_format($amountCents / 100, 2, '.', '');
}

function payment_fallback_schedules(mysqli $conn, int $sellerId, string $mode): mysqli_result
{
    $stmt = $conn->prepare(
        "SELECT request_id, inventory_product_id, conversation_id, buyer_user_id, seller_user_id,
                payment_amount_cents, payment_option, status, payment_fallback_at
           FROM scheduled_purchase_requests
          WHERE seller_user_id = ? AND payment_mode = ? AND payment_option = 'stripe'
            AND status = 'accepted' AND payment_fallback_at IS NULL FOR UPDATE"
    );
    $stmt->bind_param('is', $sellerId, $mode);
    $stmt->execute();
    return $stmt->get_result();
}

function payment_insert_fallback_message(mysqli $conn, array $schedule, string $reason): void
{
    $conversationId = (int)($schedule['conversation_id'] ?? 0);
    $buyerId = (int)($schedule['buyer_user_id'] ?? 0);
    $sellerId = (int)($schedule['seller_user_id'] ?? 0);
    if ($conversationId <= 0 || $buyerId <= 0 || $sellerId <= 0) return;

    chat_insert_system_message(
        $conn,
        $conversationId,
        $buyerId,
        $sellerId,
        'Built-in payment is unavailable. This purchase has returned to manual confirmation.',
        [
            'type' => 'payment_fallback',
            'scheduled_request_id' => (int)$schedule['request_id'],
            'inventory_product_id' => (int)$schedule['inventory_product_id'],
            'payment_fallback_reason' => $reason,
            'payment_amount_cents' => isset($schedule['payment_amount_cents']) ? (int)$schedule['payment_amount_cents'] : null,
        ]
    );
}

function payment_apply_fallback(mysqli $conn, array $schedule, string $reason): bool
{
    if (
        ($schedule['payment_option'] ?? 'manual') !== 'stripe'
        || ($schedule['status'] ?? 'accepted') !== 'accepted'
        || !empty($schedule['payment_fallback_at'])
    ) {
        return false;
    }
    $requestId = (int)$schedule['request_id'];
    $stmt = $conn->prepare(
        "UPDATE scheduled_purchase_requests spr
            SET payment_fallback_at = NOW(), payment_fallback_reason = ?
          WHERE spr.request_id = ?
            AND spr.status = 'accepted'
            AND spr.payment_fallback_at IS NULL
            AND NOT EXISTS (
                SELECT 1 FROM confirm_purchase_requests cpr
                 WHERE cpr.scheduled_request_id = spr.request_id
                   AND cpr.is_successful = 1
                   AND cpr.status IN ('buyer_accepted','auto_accepted','payment_completed')
            )
            AND NOT EXISTS (
                SELECT 1 FROM electronic_payments ep
                 WHERE ep.scheduled_request_id = spr.request_id
                   AND ep.status IN ('succeeded','refund_pending','refund_failed','refunded','disputed')
            )"
    );
    $stmt->bind_param('si', $reason, $requestId);
    $stmt->execute();
    $changed = $stmt->affected_rows > 0;
    $stmt->close();
    if (!$changed) return false;

    // A cancelled schedule posts its own chat message; a "returned to manual
    // confirmation" card there would describe a purchase that no longer exists.
    if ($reason === 'schedule_cancelled') return true;

    payment_insert_fallback_message($conn, $schedule, $reason);
    $notified = $conn->prepare(
        'UPDATE scheduled_purchase_requests SET payment_fallback_notified_at = NOW() WHERE request_id = ?'
    );
    if ($notified) {
        $notified->bind_param('i', $requestId);
        $notified->execute();
        $notified->close();
    }
    return true;
}

function payment_webhook_event_once(
    mysqli $conn,
    string $mode,
    string $eventId,
    string $eventType,
    ?string $objectId
): bool {
    $stmt = $conn->prepare(
        'INSERT IGNORE INTO stripe_webhook_events
            (payment_mode, stripe_event_id, event_type, stripe_object_id)
         VALUES (?, ?, ?, ?)'
    );
    $stmt->bind_param('ssss', $mode, $eventId, $eventType, $objectId);
    $stmt->execute();
    $inserted = $stmt->affected_rows > 0;
    $stmt->close();
    return $inserted;
}

function payment_row_by_intent(mysqli $conn, string $mode, string $intentId, bool $forUpdate = false): ?array
{
    $sql = 'SELECT electronic_payment_id, scheduled_request_id, payment_mode, status, amount_cents,
                   stripe_payment_intent_id, stripe_connected_account_id
        FROM electronic_payments WHERE payment_mode = ? AND stripe_payment_intent_id = ? LIMIT 1';
    if ($forUpdate) $sql .= ' FOR UPDATE';
    $stmt = $conn->prepare($sql);
    $stmt->bind_param('ss', $mode, $intentId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row ?: null;
}

function payment_map_intent_status(string $status): string
{
    return match ($status) {
        'requires_action', 'requires_source_action' => 'requires_action',
        'processing' => 'processing',
        'succeeded' => 'succeeded',
        'canceled' => 'canceled',
        default => 'requires_payment_method',
    };
}

function payment_succeeded_refund_reason(array $schedule, DateTimeImmutable $eventTime): ?string
{
    if (($schedule['status'] ?? 'accepted') !== 'accepted') return 'schedule_inactive';
    if (!empty($schedule['payment_fallback_at'])) return 'fallback_payment';
    [$windowStart, $windowEnd] = payment_window($schedule);
    return $eventTime < $windowStart || $eventTime >= $windowEnd ? 'late_payment' : null;
}

function payment_can_apply_intent_failure(string $currentStatus): bool
{
    return !in_array($currentStatus, ['succeeded', 'refund_pending', 'refund_failed', 'refunded', 'disputed', 'canceled'], true);
}

function payment_can_apply_refund_status(string $currentStatus, string $nextStatus): bool
{
    if ($currentStatus === 'refunded') return $nextStatus === 'refunded';
    if ($currentStatus === 'refund_failed') return in_array($nextStatus, ['refund_failed', 'refunded'], true);
    return in_array($nextStatus, ['refund_pending', 'refund_failed', 'refunded'], true);
}

/** Dispute outcomes where the seller keeps the funds. */
function payment_dispute_resolved_for_seller(string $disputeStatus): bool
{
    return in_array($disputeStatus, ['won', 'prevented', 'warning_closed'], true);
}

function payment_can_apply_dispute_status(?string $currentStatus, string $nextStatus): bool
{
    $terminal = ['won', 'lost', 'prevented', 'warning_closed'];
    return !in_array($currentStatus, $terminal, true) || $currentStatus === $nextStatus;
}

function payment_refund_needs_request(string $status, ?string $refundId): bool
{
    return $status === 'succeeded' || ($status === 'refund_pending' && ($refundId === null || $refundId === ''));
}

function payment_refund_is_complete(int $paymentAmountCents, int $refundedAmountCents): bool
{
    return $paymentAmountCents > 0 && $refundedAmountCents >= $paymentAmountCents;
}

function payment_finalize_refund_transaction(
    mysqli $conn,
    int $electronicPaymentId,
    string $stripeRefundId
): bool {
    $stmt = $conn->prepare(
        'SELECT ep.status, ep.refund_relist, ep.refund_reason, ep.payment_mode, ep.scheduled_request_id,
                ep.amount_cents, spr.inventory_product_id, spr.conversation_id,
                spr.seller_user_id AS schedule_seller_id,
                spr.buyer_user_id AS schedule_buyer_id
           FROM electronic_payments ep
           INNER JOIN scheduled_purchase_requests spr ON spr.request_id = ep.scheduled_request_id
          WHERE ep.electronic_payment_id = ?
          LIMIT 1
          FOR UPDATE'
    );
    $stmt->bind_param('i', $electronicPaymentId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$row) throw new RuntimeException('Electronic payment not found');
    if (($row['status'] ?? '') === 'refunded') return false;

    $update = $conn->prepare(
        "UPDATE electronic_payments
            SET status = 'refunded', stripe_refund_id = ?, refunded_at = NOW(), last_error_code = NULL
          WHERE electronic_payment_id = ?"
    );
    $update->bind_param('si', $stripeRefundId, $electronicPaymentId);
    $update->execute();
    $update->close();

    $productId = (int)$row['inventory_product_id'];
    $scheduleBuyerId = (int)($row['schedule_buyer_id'] ?? 0);
    if ((int)($row['refund_relist'] ?? 0) === 1 && $productId > 0 && $scheduleBuyerId > 0) {
        $active = 'Active';
        // Only relist when the item is still marked sold to this payment's buyer.
        // Without the sold_to guard a refund for an older payment could reactivate
        // an item that was already resold to someone else.
        $relist = $conn->prepare(
            'UPDATE INVENTORY
                SET item_status = ?, sold = 0, final_price = NULL, date_sold = NULL, sold_to = NULL
              WHERE product_id = ? AND sold_to = ?'
        );
        $relist->bind_param('sii', $active, $productId, $scheduleBuyerId);
        $relist->execute();
        $relist->close();
    }

    $conversationId = (int)$row['conversation_id'];
    $sellerId = (int)$row['schedule_seller_id'];
    $buyerId = (int)$row['schedule_buyer_id'];
    if ($conversationId > 0 && $sellerId > 0 && $buyerId > 0) {
        $isLateRefund = in_array(
            ($row['refund_reason'] ?? ''),
            ['late_payment', 'completion_conflict', 'fallback_payment', 'schedule_inactive'],
            true
        );
        chat_insert_system_message(
            $conn,
            $conversationId,
            $isLateRefund ? $buyerId : $sellerId,
            $isLateRefund ? $sellerId : $buyerId,
            ($row['payment_mode'] ?? '') === 'mock'
                ? 'Demo refund completed. No real money was moved.'
                : ($isLateRefund
                ? 'The electronic payment finished after the deadline and was refunded.'
                : 'The seller issued a full electronic payment refund.'),
            [
                'type' => 'payment_refunded',
                'electronic_payment_id' => $electronicPaymentId,
                'scheduled_request_id' => (int)$row['scheduled_request_id'],
                'inventory_product_id' => $productId,
                'payment_amount_cents' => (int)$row['amount_cents'],
                'payment_status' => 'refunded',
                'payment_mode' => $row['payment_mode'],
                'relisted' => (int)($row['refund_relist'] ?? 0) === 1,
                'refund_reason' => $row['refund_reason'] ?? null,
            ]
        );
    }
    return true;
}
