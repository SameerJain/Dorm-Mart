<?php

declare(strict_types=1);

require_once __DIR__ . '/../utility/load_env.php';
load_env();
require_once __DIR__ . '/../security/transport.php';

function dm_env_string(string $key, string $default = ''): string
{
    $value = getenv($key);
    if ($value === false || trim((string)$value) === '') {
        return $default;
    }
    return trim((string)$value);
}

function dm_env_bool(string $key, bool $default = false): bool
{
    $value = getenv($key);
    if ($value === false || trim((string)$value) === '') {
        return $default;
    }

    $normalized = strtolower(trim((string)$value));
    if (in_array($normalized, ['1', 'true', 'yes', 'on'], true)) {
        return true;
    }
    if (in_array($normalized, ['0', 'false', 'no', 'off'], true)) {
        return false;
    }
    return $default;
}

function dm_env_list(string $key): array
{
    $value = getenv($key);
    if ($value === false || trim((string)$value) === '') {
        return [];
    }

    return array_values(array_filter(array_map(
        static fn($item) => rtrim(trim($item), '/'),
        explode(',', (string)$value)
    )));
}

function dm_base_url(string $url): string
{
    return rtrim(trim($url), '/');
}

function dm_url_origin(string $url): string
{
    $scheme = parse_url($url, PHP_URL_SCHEME);
    $host = parse_url($url, PHP_URL_HOST);
    if (!is_string($scheme) || !is_string($host) || $scheme === '' || $host === '') {
        return dm_base_url($url);
    }

    $port = parse_url($url, PHP_URL_PORT);
    return $scheme . '://' . $host . ($port ? ":{$port}" : '');
}

function dm_request_scheme(): string
{
    return is_https_request() ? 'https' : 'http';
}

function dm_request_origin(): string
{
    $host = $_SERVER['HTTP_HOST'] ?? '';
    return $host !== '' ? dm_request_scheme() . '://' . $host : '';
}

/**
 * The public origin Railway assigned this service, e.g.
 * https://dorm-mart-production.up.railway.app. Railway injects
 * RAILWAY_PUBLIC_DOMAIN itself, so unlike Host/Origin it cannot be chosen by
 * whoever sends the request. '' when not running on Railway.
 */
function dm_platform_public_origin(): string
{
    $domain = strtolower(dm_env_string('RAILWAY_PUBLIC_DOMAIN'));
    return preg_match('/^[a-z0-9.-]+$/D', $domain) ? 'https://' . $domain : '';
}

/**
 * Off localhost the public URLs must come from configuration or the platform.
 * Deriving them from Host/Origin would let a forged header choose the domain in
 * password-reset emails and redirects.
 */
function dm_require_configured_public_url(string $key): void
{
    $host = (string)($_SERVER['HTTP_HOST'] ?? '');
    if (php_sapi_name() === 'cli' || $host === '' || dm_is_local_host($host)) {
        return;
    }
    error_log("app_config: {$key} is not set; refusing to derive it from request headers");
    throw new RuntimeException("{$key} must be configured");
}

function dm_frontend_base_url(): string
{
    $configured = dm_base_url(dm_env_string('FRONTEND_BASE_URL'));
    if ($configured !== '') {
        return $configured;
    }
    $platform = dm_platform_public_origin();
    if ($platform !== '') {
        return $platform;
    }
    dm_require_configured_public_url('FRONTEND_BASE_URL');

    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    if ($origin !== '' && filter_var($origin, FILTER_VALIDATE_URL)) {
        return dm_base_url($origin);
    }

    $requestOrigin = dm_request_origin();
    $publicUrl = dm_env_string('PUBLIC_URL');
    if ($requestOrigin === '') {
        return dm_base_url($publicUrl);
    }

    return dm_base_url($requestOrigin . '/' . ltrim($publicUrl, '/'));
}

function dm_api_base_url(): string
{
    $configured = dm_base_url(dm_env_string('API_BASE_URL'));
    if ($configured !== '') {
        return $configured;
    }
    $platform = dm_platform_public_origin();
    if ($platform !== '') {
        return $platform . '/api';
    }
    dm_require_configured_public_url('API_BASE_URL');

    $requestOrigin = dm_request_origin();
    $publicUrl = dm_env_string('PUBLIC_URL');
    if ($requestOrigin === '') {
        return dm_base_url('/api');
    }

    $publicPath = trim($publicUrl, '/');
    return dm_base_url($requestOrigin . ($publicPath !== '' ? "/{$publicPath}" : '') . '/api');
}

function dm_api_url(string $path): string
{
    return dm_api_base_url() . '/' . ltrim($path, '/');
}

function dm_frontend_url(string $hashRoute): string
{
    return dm_frontend_base_url() . '/#/' . ltrim($hashRoute, '#/');
}

function dm_cors_allowed_origins(): array
{
    $origins = array_map('dm_url_origin', dm_env_list('CORS_ALLOWED_ORIGINS'));

    $frontend = dm_base_url(dm_env_string('FRONTEND_BASE_URL'));
    if ($frontend !== '') {
        $origins[] = dm_url_origin($frontend);
    }

    $requestOrigin = dm_request_origin();
    // Same-origin calls are already covered when FRONTEND_BASE_URL is configured.
    // Only trust the Host-derived origin on local hosts; in production the
    // Host header is attacker-controlled and must never become an allowlist entry.
    $requestHost = (string)($_SERVER['HTTP_HOST'] ?? '');
    if ($requestOrigin !== '' && dm_is_local_host($requestHost)) {
        $origins[] = $requestOrigin;
    }

    // Only a configured API URL is added here. dm_api_base_url() may refuse
    // (throw) when nothing is configured, and the request's own origin above
    // already covers same-origin calls, so CORS never depends on it.
    $apiConfigured = dm_base_url(dm_env_string('API_BASE_URL'));
    if ($apiConfigured !== '') {
        $origins[] = dm_url_origin($apiConfigured);
    }

    return array_values(array_unique(array_filter(array_map('dm_base_url', $origins))));
}

function dm_is_local_host(string $host): bool
{
    return $host === 'localhost'
        || str_starts_with($host, 'localhost:')
        || str_starts_with($host, '127.0.0.1')
        || str_starts_with($host, '[::1]');
}

function dm_is_allowed_redirect_host(string $host): bool
{
    $urls = array_merge(dm_env_list('CORS_ALLOWED_ORIGINS'), [
        dm_base_url(dm_env_string('FRONTEND_BASE_URL')),
        dm_base_url(dm_env_string('API_BASE_URL')),
    ]);

    foreach ($urls as $url) {
        $allowedHost = parse_url($url, PHP_URL_HOST);
        if (!is_string($allowedHost) || $allowedHost === '') {
            continue;
        }

        $port = parse_url($url, PHP_URL_PORT);
        if ($host === ($port ? "{$allowedHost}:{$port}" : $allowedHost)) {
            return true;
        }
    }

    return false;
}

function dm_mail_from_email(): string
{
    return dm_env_string('MAIL_FROM_EMAIL', dm_env_string('GMAIL_USERNAME'));
}

function dm_mail_from_name(): string
{
    return dm_env_string('MAIL_FROM_NAME', 'Dorm Mart');
}

function dm_mail_reply_to_email(): string
{
    return dm_env_string('MAIL_REPLY_TO_EMAIL', dm_mail_from_email());
}

function dm_mail_reply_to_name(): string
{
    return dm_env_string('MAIL_REPLY_TO_NAME', 'Dorm Mart Support');
}

function dm_support_email(): string
{
    return dm_env_string('SUPPORT_EMAIL', dm_mail_reply_to_email());
}

function dm_smtp_host(): string
{
    return dm_env_string('SMTP_HOST', 'smtp.gmail.com');
}

function dm_smtp_port(): int
{
    return (int)dm_env_string('SMTP_PORT', '587');
}

function dm_smtp_secure(): string
{
    return strtolower(dm_env_string('SMTP_SECURE', 'starttls'));
}

function dm_smtp_timeout(): int
{
    return max(1, (int)dm_env_string('SMTP_TIMEOUT', '10'));
}

function dm_smtp_allow_self_signed(): bool
{
    return dm_env_bool('SMTP_ALLOW_SELF_SIGNED', false);
}

function dm_log_auth_event(string $flow, string $requestId, string $event, array $context = []): void
{
    $payload = array_merge([
        'component' => 'auth',
        'flow' => $flow,
        'request_id' => $requestId,
        'event' => $event,
    ], $context);

    error_log((string)json_encode($payload, JSON_UNESCAPED_SLASHES));
}

function dm_payments_enabled(): bool
{
    return dm_env_bool('PAYMENTS_ENABLED', false);
}

/**
 * Demo mode: every account uses mock transactions, so the whole payment flow
 * works with no Stripe keys and no money moving. It ends the moment real
 * payments are enabled; PAYMENTS_DEMO_MODE=false hides built-in payment instead.
 */
function dm_payments_demo_mode(): bool
{
    return !dm_payments_enabled() && dm_env_bool('PAYMENTS_DEMO_MODE', true);
}

function dm_stripe_secret_key(string $mode): string
{
    return dm_env_string($mode === 'live' ? 'STRIPE_LIVE_SECRET_KEY' : 'STRIPE_TEST_SECRET_KEY');
}

function dm_stripe_publishable_key(string $mode): string
{
    return dm_env_string($mode === 'live' ? 'STRIPE_LIVE_PUBLISHABLE_KEY' : 'STRIPE_TEST_PUBLISHABLE_KEY');
}

function dm_stripe_webhook_secret(string $mode): string
{
    return dm_env_string($mode === 'live' ? 'STRIPE_LIVE_WEBHOOK_SECRET' : 'STRIPE_TEST_WEBHOOK_SECRET');
}

function dm_stripe_account_webhook_secret(string $mode): string
{
    return dm_env_string(
        $mode === 'live' ? 'STRIPE_LIVE_ACCOUNT_WEBHOOK_SECRET' : 'STRIPE_TEST_ACCOUNT_WEBHOOK_SECRET'
    );
}

function dm_stripe_payment_method_configuration(string $mode): string
{
    return dm_env_string(
        $mode === 'live'
            ? 'STRIPE_LIVE_PAYMENT_METHOD_CONFIGURATION'
            : 'STRIPE_TEST_PAYMENT_METHOD_CONFIGURATION'
    );
}

function dm_stripe_checkout_domain(): string
{
    return dm_url_origin(dm_frontend_base_url());
}

/** Format a stored UTC datetime as ISO-8601 (ATOM); null for empty or unparseable input. */
function dm_utc_atom($value): ?string
{
    if ($value === null || $value === '') {
        return null;
    }
    $date = date_create((string)$value, new DateTimeZone('UTC'));
    return $date ? $date->format(DateTime::ATOM) : null;
}
