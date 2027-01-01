<?php
// Transport-level policy shared by router.php and the API. Kept free of
// dependencies so the router can load it before any app config.

// Only explicitly configured peers may supply forwarding headers. Never trust
// all private addresses: other hosts on that network are not necessarily proxies.
function request_from_trusted_proxy(): bool
{
    $remote = @inet_pton((string)($_SERVER['REMOTE_ADDR'] ?? ''));
    if ($remote === false) return false;
    foreach (explode(',', (string)getenv('TRUSTED_PROXY_IPS')) as $entry) {
        $parts = explode('/', trim($entry), 2);
        $network = @inet_pton($parts[0]);
        if ($network === false || strlen($network) !== strlen($remote)) continue;
        $bits = $parts[1] ?? (string)(strlen($network) * 8);
        if (!ctype_digit($bits) || (int)$bits > strlen($network) * 8) continue;
        $bytes = intdiv((int)$bits, 8);
        $remaining = (int)$bits % 8;
        if (substr($remote, 0, $bytes) !== substr($network, 0, $bytes)) continue;
        if ($remaining && ((ord($remote[$bytes]) ^ ord($network[$bytes])) & (255 << (8 - $remaining)))) continue;
        return true;
    }
    return false;
}

function request_client_ip(): string
{
    $remote = trim((string)($_SERVER['REMOTE_ADDR'] ?? ''));
    if (request_from_trusted_proxy()) {
        // Railway puts the visitor's address in X-Real-IP. Its X-Forwarded-For
        // ends with one of its own edge servers, which made every visitor look
        // like they were in Chicago, Washington or New York.
        $real = trim((string)($_SERVER['HTTP_X_REAL_IP'] ?? ''));
        if (filter_var($real, FILTER_VALIDATE_IP)) return inet_ntop(inet_pton($real));
        // Other proxies append the connecting address. Earlier entries may have
        // been supplied by the client itself.
        $chain = explode(',', (string)($_SERVER['HTTP_X_FORWARDED_FOR'] ?? ''));
        $forwarded = trim((string)end($chain));
        if (filter_var($forwarded, FILTER_VALIDATE_IP)) return inet_ntop(inet_pton($forwarded));
    }
    return filter_var($remote, FILTER_VALIDATE_IP) ? inet_ntop(inet_pton($remote)) : 'unknown';
}

// The address that rate limits count. One home or phone controls a whole IPv6
// /64, so counting single addresses would let it reset every limit at will.
function request_throttle_ip(): string
{
    $ip = request_client_ip();
    $packed = @inet_pton($ip);
    if ($packed === false || strlen($packed) !== 16 || str_starts_with($ip, '::ffff:')) return $ip;
    return inet_ntop(substr($packed, 0, 8) . str_repeat("\0", 8));
}

function is_https_request(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (request_from_trusted_proxy()
            && strtolower(trim((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''))) === 'https');
}

// Logins only work on the main address, so www visitors are sent there.
function main_site_redirect(string $host, string $uri): ?string
{
    return strtolower($host) === 'www.dormmart.me' ? 'https://dormmart.me/' . ltrim($uri, '/') : null;
}

function security_csp_header(): string
{
    // Stripe.js/Payment Element and Link require these specific origins.
    // https://docs.stripe.com/security/guide#content-security-policy
    // Cloudflare Web Analytics: beacon script + cookieless page-view reports.
    // img-src keeps https: because seeded listings reference externally hosted photos.
    return "default-src 'self'; base-uri 'self'; object-src 'none'; form-action 'self'; script-src 'self' https://challenges.cloudflare.com https://static.cloudflareinsights.com https://js.stripe.com https://*.js.stripe.com; frame-src https://challenges.cloudflare.com https://js.stripe.com https://*.js.stripe.com https://hooks.stripe.com https://link.com https://*.link.com; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; font-src 'self' https://fonts.gstatic.com; img-src 'self' data: blob: https:; media-src 'self' blob:; connect-src 'self' https://challenges.cloudflare.com https://cloudflareinsights.com https://api.stripe.com https://link.com https://*.link.com; frame-ancestors 'none';";
}
