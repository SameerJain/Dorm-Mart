<?php
declare(strict_types=1);

// Pure-function checks for shared API helpers. No database or network.

require_once __DIR__ . '/../helpers/file_stream.php';
require_once __DIR__ . '/../helpers/inventory.php';
require_once __DIR__ . '/../helpers/promo_unsubscribe.php';
require_once __DIR__ . '/../helpers/request.php';
require_once __DIR__ . '/../utility/transactional_email_html.php';

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$checks = 0;

function expect_same($actual, $expected, string $message): void
{
    global $checks;
    $checks++;
    if ($actual !== $expected) {
        fwrite(STDERR, "FAIL: {$message}\nExpected: " . var_export($expected, true)
            . "\nActual: " . var_export($actual, true) . "\n");
        exit(1);
    }
}

// --- parse_byte_range ---
expect_same(parse_byte_range(null, 1000), null, 'no Range header serves the whole file');
expect_same(parse_byte_range('bytes=0-99', 1000), [0, 99], 'explicit range');
expect_same(parse_byte_range('bytes=500-', 1000), [500, 999], 'open-ended range');
expect_same(parse_byte_range('bytes=-100', 1000), [900, 999], 'suffix range');
expect_same(parse_byte_range('bytes=-5000', 1000), [0, 999], 'suffix larger than file');
expect_same(parse_byte_range('bytes=900-5000', 1000), [900, 999], 'end clamped to file size');
expect_same(parse_byte_range('bytes=0-1', 1000), [0, 1], 'Safari probe range');
expect_same(parse_byte_range('bytes=1000-', 1000), false, 'start past end is unsatisfiable');
expect_same(parse_byte_range('bytes=50-10', 1000), false, 'reversed range is unsatisfiable');
expect_same(parse_byte_range('bytes=-0', 1000), false, 'empty suffix is unsatisfiable');
expect_same(parse_byte_range('bytes=0-1,5-9', 1000), null, 'multi-range falls back to full file');
expect_same(parse_byte_range('items=0-1', 1000), null, 'non-byte unit ignored');
expect_same(parse_byte_range('bytes=-', 1000), null, 'empty range ignored');
expect_same(parse_byte_range('bytes=0-10', 0), null, 'empty file served whole');

// --- promo unsubscribe tokens ---
$secret = 'test-secret';
$token = promo_unsubscribe_token(42, $secret);
expect_same(promo_unsubscribe_verify($token, $secret), 42, 'valid token verifies');
expect_same(promo_unsubscribe_verify($token, 'other-secret'), null, 'token from another secret rejected');
expect_same(promo_unsubscribe_verify('43' . substr($token, 2), $secret), null, 'user id swapped into a token rejected');
expect_same(promo_unsubscribe_verify('42.' . str_repeat('0', 64), $secret), null, 'forged signature rejected');
expect_same(promo_unsubscribe_verify('garbage', $secret), null, 'malformed token rejected');
expect_same(promo_unsubscribe_verify($token, ''), null, 'no secret configured rejects everything');

// --- digest package ---
$items = [
    ['title' => 'Desk lamp', 'price' => 0.0, 'url' => 'https://dormmart.me/#/app/viewProduct/1', 'image_url' => null],
    ['title' => 'Mini fridge', 'price' => 40.0, 'url' => 'https://dormmart.me/#/app/viewProduct/2', 'image_url' => 'https://dormmart.me/images/fridge.jpg'],
];
$withLink = dm_promotional_items_package('Ava', $items, 'https://dormmart.me/api/email/unsubscribe.php?token=x');
expect_same($withLink['headers']['List-Unsubscribe'] ?? null, '<https://dormmart.me/api/email/unsubscribe.php?token=x>', 'List-Unsubscribe header set');
expect_same($withLink['headers']['List-Unsubscribe-Post'] ?? null, 'List-Unsubscribe=One-Click', 'one-click header set');
expect_same(str_contains($withLink['text'], 'Desk lamp - Free'), true, '$0 items are labelled Free');
// The object-fit check only means something if an image was actually rendered.
expect_same(str_contains($withLink['html'], '<img src="https://dormmart.me/images/fridge.jpg"'), true, 'item image rendered');
expect_same(str_contains($withLink['html'], 'object-fit'), false, 'email images do not rely on object-fit');
$withoutLink = dm_promotional_items_package('Ava', $items);
expect_same(isset($withoutLink['headers']), false, 'no unsubscribe headers without a link');

// --- price_has_blocked_digits ---
expect_same(price_has_blocked_digits('12.50'), false, 'ordinary price is allowed');
expect_same(price_has_blocked_digits('4.20'), true, 'blocked digits are caught across the decimal point');
expect_same(price_has_blocked_digits('4.2'), false, 'the check reads the digits as typed');
expect_same(price_has_blocked_digits('$1,337.69'), true, 'formatting characters are ignored');

require_once __DIR__ . '/../security/rate_limit.php';
require_once __DIR__ . '/../security/transport.php';
require_once __DIR__ . '/../auth/device_history.php';
$originalServer = $_SERVER;
$originalProxies = getenv('TRUSTED_PROXY_IPS');
putenv('TRUSTED_PROXY_IPS=');
$_SERVER = ['REMOTE_ADDR' => '198.51.100.10', 'HTTP_X_FORWARDED_FOR' => '203.0.113.99', 'HTTP_X_FORWARDED_PROTO' => 'https'];
expect_same(request_client_ip(), '198.51.100.10', 'direct requests cannot forge throttle IPs');
expect_same(login_request_ip(), '198.51.100.10', 'direct requests cannot forge device IPs');
expect_same(is_https_request(), false, 'direct requests cannot forge HTTPS');
expect_same(dm_request_scheme(), 'http', 'request URLs ignore untrusted forwarded scheme');
putenv('TRUSTED_PROXY_IPS=192.0.2.0/24,2001:db8:1::/48');
$_SERVER['REMOTE_ADDR'] = '192.0.2.5';
$_SERVER['HTTP_X_FORWARDED_FOR'] = '1.1.1.1, 203.0.113.7';
expect_same(request_client_ip(), '203.0.113.7', 'trusted edge uses appended client address');
expect_same(login_request_ip(), '203.0.113.7', 'device history shares throttle trust rule');
$_SERVER['HTTP_X_FORWARDED_FOR'] = '198.51.100.20, 203.0.113.50';
$_SERVER['HTTP_X_REAL_IP'] = '198.51.100.20';
expect_same(login_request_ip(), '198.51.100.20', 'Railway visitor address wins over its edge server');
$_SERVER['HTTP_X_REAL_IP'] = 'invalid';
expect_same(request_client_ip(), '203.0.113.50', 'a malformed X-Real-IP is ignored');
$_SERVER['HTTP_X_REAL_IP'] = '198.51.100.20';
$_SERVER['REMOTE_ADDR'] = '192.0.3.5';
expect_same(request_client_ip(), '192.0.3.5', 'an untrusted peer cannot forge X-Real-IP');
$_SERVER['REMOTE_ADDR'] = '192.0.2.5';
unset($_SERVER['HTTP_X_REAL_IP']);
$_SERVER['HTTP_X_FORWARDED_FOR'] = '1.1.1.1, 203.0.113.7';
expect_same(is_https_request(), true, 'trusted proxy can report HTTPS');
expect_same(dm_request_scheme(), 'https', 'scheme agrees with HTTPS detection');
$_SERVER['REMOTE_ADDR'] = '192.0.3.5';
expect_same(request_client_ip(), '192.0.3.5', 'neighboring subnet is not trusted');
$_SERVER['REMOTE_ADDR'] = '2001:db8:1::5';
expect_same(request_client_ip(), '203.0.113.7', 'IPv6 proxy range is supported');
$_SERVER['HTTP_X_FORWARDED_FOR'] = '203.0.113.7, invalid';
expect_same(request_client_ip(), '2001:db8:1::5', 'invalid appended hop fails closed');
putenv('TRUSTED_PROXY_IPS=invalid,0.0.0.0/99');
expect_same(request_client_ip(), '2001:db8:1::5', 'malformed proxy configuration fails closed');
foreach ([
    '2001:db8:2:3::5' => '2001:db8:2:3::',
    '2001:db8:2:3:ffff::9' => '2001:db8:2:3::',
    '2001:db8:2:4::5' => '2001:db8:2:4::',
    '::ffff:198.51.100.10' => '::ffff:198.51.100.10',
    '198.51.100.10' => '198.51.100.10',
] as $address => $counted) {
    $_SERVER = ['REMOTE_ADDR' => $address];
    expect_same(request_throttle_ip(), $counted, "rate limits count {$address} as {$counted}");
}
foreach (['localhost', 'localhost:8080', '127.0.0.1', '127.0.0.1:18273', '[::1]:80'] as $host) {
    expect_same(dm_is_local_host($host), true, "{$host} is local");
}
foreach (['127.0.0.1.evil.test', '127.0.0.10', '[::1].evil.test', 'localhost:80.evil.test', 'dormmart.me'] as $host) {
    expect_same(dm_is_local_host($host), false, "{$host} is not local");
}

// --- main_site_redirect ---
foreach ([
    ['www.dormmart.me', '/', 'https://dormmart.me/'],
    ['WWW.DormMart.me', '/about.html?ref=flyer', 'https://dormmart.me/about.html?ref=flyer'],
    ['www.dormmart.me', '//evil.test/x', 'https://dormmart.me/evil.test/x'],
    ['dormmart.me', '/', null],
    ['www.dormmart.me.evil.test', '/', null],
    ['localhost:8080', '/', null],
] as [$host, $uri, $target]) {
    expect_same(main_site_redirect($host, $uri), $target, "{$host}{$uri} goes to the right address");
}

// --- save_photo_without_metadata ---
require_once __DIR__ . '/../helpers/image_upload.php';
$photo = imagecreatetruecolor(40, 20);
imagefilledrectangle($photo, 0, 0, 19, 19, imagecolorallocate($photo, 255, 0, 0));
ob_start();
imagejpeg($photo);
$jpeg = (string)ob_get_clean();
$photoPath = (string)tempnam(sys_get_temp_dir(), 'dm_photo');
// Orientation 6: the camera was held upright, so the red left half belongs on top.
$exif = "Exif\0\0MM\0*\0\0\0\x08\0\x01\x01\x12\0\x03\0\0\0\x01\0\x06\0\0\0\0\0\0GPS-SECRET";
file_put_contents($photoPath, substr($jpeg, 0, 2) . "\xFF\xE1" . pack('n', strlen($exif) + 2) . $exif . substr($jpeg, 2));
expect_same(save_photo_without_metadata($photoPath, 'image/jpeg', $photoPath . '.jpg'), true, 'photo is saved');
expect_same(str_contains((string)file_get_contents($photoPath . '.jpg'), 'GPS-SECRET'), false, 'hidden photo details are dropped');
$saved = imagecreatefromjpeg($photoPath . '.jpg');
expect_same([imagesx($saved), imagesy($saved)], [20, 40], 'photo is stored upright');
expect_same((imagecolorat($saved, 10, 5) >> 16) > 200 && (imagecolorat($saved, 10, 35) >> 16) < 50, true, 'photo is turned the right way');
$clear = imagecreatetruecolor(1000, 500);
imagealphablending($clear, false);
imagesavealpha($clear, true);
imagefill($clear, 0, 0, imagecolorallocatealpha($clear, 0, 0, 0, 127));
imagepng($clear, $photoPath);
save_photo_without_metadata($photoPath, 'image/png', $photoPath . '.png', 800);
$saved = imagecreatefrompng($photoPath . '.png');
expect_same([imagesx($saved), imagesy($saved), imagecolorat($saved, 5, 5) >> 24], [800, 400, 127], 'resized PNG keeps its transparency');
file_put_contents($photoPath, 'not a photo');
expect_same(save_photo_without_metadata($photoPath, 'image/webp', $photoPath . '.webp'), false, 'unreadable files are reported');
array_map('unlink', glob($photoPath . '*'));

$_SERVER = ['REMOTE_ADDR' => '198.51.100.10', 'HTTPS' => 'on', 'HTTP_X_FORWARDED_PROTO' => 'http'];
expect_same(is_https_request(), true, 'native TLS takes precedence');
$_SERVER = $originalServer;
putenv($originalProxies === false ? 'TRUSTED_PROXY_IPS' : 'TRUSTED_PROXY_IPS=' . $originalProxies);
$directives = [];
foreach (explode(';', security_csp_header()) as $directive) {
    $parts = preg_split('/\s+/', trim($directive));
    $directives[array_shift($parts)] = $parts;
}
foreach (['script-src' => ['https://static.cloudflareinsights.com', 'https://js.stripe.com', 'https://*.js.stripe.com'],
          'frame-src' => ['https://js.stripe.com', 'https://*.js.stripe.com', 'https://hooks.stripe.com', 'https://link.com', 'https://*.link.com'],
          'connect-src' => ['https://cloudflareinsights.com', 'https://api.stripe.com', 'https://link.com', 'https://*.link.com']] as $directive => $origins) {
    foreach ($origins as $origin) {
        expect_same(in_array($origin, $directives[$directive] ?? [], true), true, "$directive permits $origin");
    }
    expect_same(in_array('*', $directives[$directive], true), false, "$directive does not permit all origins");
}

// --- property checks over generated inputs -----------------------------------
// Each property runs on many seeded inputs, so a regression in a boundary or a
// clamp cannot hide behind the hand-picked examples above.
mt_srand(20261207);

function property_case(string $name, callable $generate, callable $holds, int $runs = 200): void
{
    global $checks;
    for ($i = 0; $i < $runs; $i++) {
        $input = $generate();
        $checks++;
        if (!$holds($input)) {
            fwrite(STDERR, "FAIL: property '{$name}' failed at case {$i}: "
                . var_export($input, true) . "\n");
            exit(1);
        }
    }
}

property_case(
    'a generated byte range comes back unchanged',
    static function (): array {
        $size = mt_rand(1, 2000000);
        $start = mt_rand(0, $size - 1);
        return [$size, $start, mt_rand($start, $size - 1)];
    },
    static fn(array $case): bool =>
        parse_byte_range("bytes={$case[1]}-{$case[2]}", $case[0]) === [$case[1], $case[2]]
);

property_case(
    'an open-ended range runs to the last byte',
    static function (): array {
        $size = mt_rand(1, 2000000);
        return [$size, mt_rand(0, $size - 1)];
    },
    static fn(array $case): bool =>
        parse_byte_range("bytes={$case[1]}-", $case[0]) === [$case[1], $case[0] - 1]
);

property_case(
    'a suffix range counts back from the end',
    static function (): array {
        $size = mt_rand(1, 2000000);
        return [$size, mt_rand(1, $size)];
    },
    static fn(array $case): bool =>
        parse_byte_range("bytes=-{$case[1]}", $case[0]) === [$case[0] - $case[1], $case[0] - 1]
);

property_case(
    'a reversed or past-the-end start is unsatisfiable',
    static function (): array {
        $size = mt_rand(1, 2000000);
        if (mt_rand(0, 1) === 0) {
            $end = mt_rand(0, $size - 1);
            return [$size, mt_rand($end + 1, $size), $end];
        }
        $start = mt_rand($size, $size + 100);
        return [$size, $start, mt_rand($start, $start + 200)];
    },
    static fn(array $case): bool =>
        parse_byte_range("bytes={$case[1]}-{$case[2]}", $case[0]) === false
);

property_case(
    'a generated unsubscribe token verifies for its user and secret',
    static fn(): array => [mt_rand(1, 999999999), bin2hex(random_bytes(16))],
    static fn(array $case): bool =>
        promo_unsubscribe_verify(promo_unsubscribe_token($case[0], $case[1]), $case[1]) === $case[0]
);

property_case(
    'changing one signature character invalidates a token',
    static function (): array {
        $userId = mt_rand(1, 999999);
        $secret = bin2hex(random_bytes(16));
        $token = promo_unsubscribe_token($userId, $secret);
        $offset = strlen((string)$userId) + 1 + mt_rand(0, 63);
        $replacement = $token[$offset] === 'a' ? 'b' : 'a';
        return [substr_replace($token, $replacement, $offset, 1), $secret];
    },
    static fn(array $case): bool => promo_unsubscribe_verify($case[0], $case[1]) === null
);

property_case(
    'a random string never verifies as a token',
    static fn(): string => random_bytes(mt_rand(1, 90)),
    static fn(string $token): bool => promo_unsubscribe_verify($token, 'test-secret') === null
);

property_case(
    'a flat JSON object round-trips',
    static function (): array {
        $object = [];
        for ($i = 0, $n = mt_rand(0, 8); $i < $n; $i++) {
            $object['key' . mt_rand(0, 20)] = mt_rand(-100000, 100000);
        }
        return $object;
    },
    static fn(array $object): bool =>
        decode_json_object((string)json_encode((object)$object)) === $object
);

property_case(
    'JSON that is not an object is refused',
    static fn(): string => (string)json_encode([mt_rand(-5, 5), 'text', true, null][mt_rand(0, 3)]),
    static fn(string $raw): bool => decode_json_object($raw) === null
);

property_case(
    'a body over the limit is refused before decoding',
    static fn(): string => str_repeat('a', MAX_JSON_REQUEST_BYTES + mt_rand(1, 1000)),
    static fn(string $raw): bool => decode_json_object($raw) === null,
    5
);

$propertyServer = $_SERVER;
$propertyProxies = getenv('TRUSTED_PROXY_IPS');
putenv('TRUSTED_PROXY_IPS=192.0.2.0/24');

property_case(
    'an untrusted peer never lends a forwarded address',
    static function (): array {
        $first = mt_rand(1, 223);
        if ($first === 192) $first = 193;
        $remote = "{$first}." . mt_rand(0, 255) . '.' . mt_rand(0, 255) . '.' . mt_rand(1, 254);
        $forwarded = mt_rand(0, 1)
            ? '203.0.113.' . mt_rand(1, 254)
            : random_bytes(mt_rand(1, 20));
        return [$remote, $forwarded];
    },
    static function (array $case): bool {
        $_SERVER = ['REMOTE_ADDR' => $case[0], 'HTTP_X_FORWARDED_FOR' => $case[1]];
        return request_client_ip() === $case[0];
    }
);

property_case(
    'a trusted proxy uses the last valid forwarded hop',
    static function (): array {
        $client = mt_rand(1, 223) . '.' . mt_rand(0, 255) . '.' . mt_rand(0, 255) . '.' . mt_rand(1, 254);
        $prefix = mt_rand(0, 1) ? '198.51.100.' . mt_rand(1, 254) : 'not-an-ip';
        return [$client, $prefix];
    },
    static function (array $case): bool {
        $_SERVER = [
            'REMOTE_ADDR' => '192.0.2.' . mt_rand(1, 254),
            'HTTP_X_FORWARDED_FOR' => $case[1] . ', ' . $case[0],
        ];
        return request_client_ip() === $case[0];
    }
);

property_case(
    'a trusted proxy with an invalid last hop falls back to the peer',
    static fn(): string => '192.0.2.' . mt_rand(1, 254),
    static function (string $remote): bool {
        $_SERVER = ['REMOTE_ADDR' => $remote, 'HTTP_X_FORWARDED_FOR' => '203.0.113.7, invalid'];
        return request_client_ip() === $remote;
    }
);

$_SERVER = $propertyServer;
putenv($propertyProxies === false ? 'TRUSTED_PROXY_IPS' : 'TRUSTED_PROXY_IPS=' . $propertyProxies);

// Listing dates follow the campus calendar, not UTC: an evening in Buffalo is already tomorrow there.
expect_same(campus_date(new DateTimeImmutable('2026-12-29 01:30:00 UTC')), '2026-12-28', 'an evening sale is dated that day');
expect_same(campus_date(new DateTimeImmutable('2026-07-02 03:59:00 UTC')), '2026-07-01', 'daylight saving time is followed');
expect_same(campus_date(new DateTimeImmutable('2026-12-28 17:00:00 UTC')), '2026-12-28', 'a midday sale is dated that day');

echo "PASS: {$checks} helper checks\n";
