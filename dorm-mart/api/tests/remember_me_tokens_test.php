<?php
declare(strict_types=1);

// Per-device remember-me tokens (api/auth/auth_handle.php): parsing plus the
// issue / rotate / theft-revoke / cascade lifecycle against a scratch database.
// No network. The database section is skipped when no local database is reachable.

require_once __DIR__ . '/../auth/auth_handle.php';
require_once __DIR__ . '/../database/db_connect.php';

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

function expect_true(bool $actual, string $message): void
{
    expect_same($actual, true, $message);
}

// --- offline: cookie parsing ---
$parsed = parse_remember_cookie('7:42:' . str_repeat('a', 64));
expect_same($parsed, [7, 42, str_repeat('a', 64)], 'valid userId:tokenId:secret parses');
expect_same(parse_remember_cookie('7:' . str_repeat('b', 64)), null, 'legacy two-part cookie is not a device token');
expect_same(parse_remember_cookie('garbage'), null, 'malformed cookie rejected');
expect_same(parse_remember_cookie('7:42:' . str_repeat('z', 64)), null, 'non-hex secret rejected');
expect_same(parse_remember_cookie('0:42:' . str_repeat('a', 64)), null, 'zero user id rejected');
expect_same(parse_remember_cookie('7:0:' . str_repeat('a', 64)), null, 'zero token id rejected');

// Generated ids and secrets must survive the cookie format unchanged; the
// examples above only cover one length of each part.
mt_srand(20261207);
for ($i = 0; $i < 200; $i++) {
    $uid = mt_rand(1, 999999999);
    $tid = mt_rand(1, 999999999);
    $secret = bin2hex(random_bytes(32));
    expect_same(parse_remember_cookie("{$uid}:{$tid}:{$secret}"), [$uid, $tid, $secret],
        'a generated device cookie parses back unchanged');
}

// --- offline: table shape guards the cascade decision ---
$schemaFile = dirname(__DIR__, 2) . '/schema/remember_me_tokens.sql';
$schemaSql = file_get_contents($schemaFile);
expect_true($schemaSql !== false, 'remember_me_tokens table file exists');
expect_true(str_contains((string)$schemaSql, 'REFERENCES user_accounts(user_id) ON DELETE CASCADE'), 'tokens cascade with the user, so fixture reset needs no extra entry');
$migrateData = file_get_contents(__DIR__ . '/../database/migrate_data.php');
expect_true(!str_contains((string)$migrateData, 'remember_me_tokens'), 'cascaded table stays out of SEED_OWNED_ROWS');
$authSrc = file_get_contents(__DIR__ . '/../auth/auth_handle.php');
expect_true(str_contains($authSrc, 'remember_me_tokens'), 'session restore reads the device table, not the single hash column');

// --- offline: server-side idle and absolute session timeout (no remember cookie) ---
unset($_COOKIE[REMEMBER_COOKIE]);
@auth_boot_session();
$_SESSION = ['user_id' => 7, 'session_started_at' => time() - 60, 'last_activity_at' => time() - 60];
@ensure_session();
expect_same($_SESSION['user_id'] ?? null, 7, 'active session survives');
expect_true(time() - $_SESSION['last_activity_at'] <= 1, 'request refreshes last activity');
$_SESSION = ['user_id' => 7, 'session_started_at' => time() - 60, 'last_activity_at' => time() - SESSION_IDLE_SECONDS - 1];
@ensure_session();
expect_same($_SESSION['user_id'] ?? null, null, 'idle session past 30 minutes is dropped');
$_SESSION = ['user_id' => 7, 'session_started_at' => time() - SESSION_ABSOLUTE_SECONDS - 1, 'last_activity_at' => time()];
@ensure_session();
expect_same($_SESSION['user_id'] ?? null, null, 'session older than 12 hours is dropped even when active');
$_SESSION = ['two_factor_pending' => 1, 'session_started_at' => time() - SESSION_ABSOLUTE_SECONDS - 1, 'last_activity_at' => time() - SESSION_IDLE_SECONDS - 1];
@regenerate_session_on_login();
$_SESSION['user_id'] = 7;
@ensure_session();
expect_same($_SESSION['user_id'] ?? null, 7, 'signing in on an expired session starts fresh timers');
expect_same($_SESSION['two_factor_pending'] ?? null, 1, 'signing in keeps the rest of the session');
$_SESSION = [];

// --- against a scratch database ---
mysqli_report(MYSQLI_REPORT_OFF);
$host = getenv('DB_HOST') ?: '127.0.0.1';
if (!in_array(strtolower($host), ['127.0.0.1', 'localhost', '::1'], true)) {
    echo "PASS: {$checks} remember-me checks without a database. SKIPPED: the scratch-database section (DB_HOST is not local)\n";
    exit(0);
}
$scratch = 'dm_remember_me_test_' . getmypid();
$admin = @new mysqli($host, getenv('DB_USERNAME') ?: 'root', getenv('DB_PASSWORD') ?: '');
if ($admin->connect_errno) {
    echo "PASS: {$checks} remember-me checks without a database. SKIPPED: the scratch-database section (no local database)\n";
    exit(0);
}
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

require_once __DIR__ . '/../database/schema_sync.php';

register_shutdown_function(static function () use ($host, $scratch): void {
    $cleaner = @new mysqli($host, getenv('DB_USERNAME') ?: 'root', getenv('DB_PASSWORD') ?: '');
    if ($cleaner->connect_errno) return;
    $cleaner->query("DROP DATABASE IF EXISTS `{$scratch}`");
    $cleaner->query('DROP DATABASE IF EXISTS `' . schema_shadow_name($scratch) . '`');
    $cleaner->close();
});

// Point db() at the scratch database: load_env() never overrides a key that is already set.
$originalDbName = getenv('DB_NAME');
putenv('DB_NAME=' . $scratch);
$admin->query("CREATE DATABASE `{$scratch}` CHARACTER SET utf8mb4");
$admin->select_db($scratch);
$conn = db();
schema_sync_run($conn, dirname(__DIR__, 2) . '/schema');
$conn->close();

$conn = db();
$conn->query("INSERT INTO user_accounts (first_name, last_name, grad_month, grad_year, email, hash_pass) VALUES ('Rem', 'Ember', 5, 2027, 'remember.me.test@buffalo.edu', 'x')");
$userId = (int)$conn->insert_id;
$conn->close();

// Two devices each get their own token, and both verify: the old single slot
// overwrote the first device here.
$cookieA = issue_remember_cookie($userId);
$cookieB = issue_remember_cookie($userId);
expect_true($cookieA !== $cookieB, 'two devices hold different tokens');
foreach (['A' => $cookieA, 'B' => $cookieB] as $label => $cookie) {
    $parts = parse_remember_cookie($cookie);
    expect_true($parts !== null, "device {$label} cookie parses");
    [$uid, $tid, $secret] = $parts;
    expect_same($uid, $userId, "device {$label} cookie belongs to the user");
    $conn = db();
    $stmt = $conn->prepare('SELECT token_hash FROM remember_me_tokens WHERE token_id = ? AND user_id = ?');
    $stmt->bind_param('ii', $tid, $uid);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    $conn->close();
    expect_true($row !== null, "device {$label} row stored");
    expect_true(password_verify($secret, (string)$row['token_hash']), "device {$label} secret verifies");
}

// Restoring a session rotates the secret: the presented secret stops verifying.
$_COOKIE[REMEMBER_COOKIE] = $cookieA;
$_SESSION = [];
ensure_session();
expect_same((int)($_SESSION['user_id'] ?? 0), $userId, 'session hydrates from the device cookie');
[$uidA, $tidA, $secretA] = parse_remember_cookie($cookieA);
$conn = db();
$stmt = $conn->prepare('SELECT token_hash FROM remember_me_tokens WHERE token_id = ? AND user_id = ?');
$stmt->bind_param('ii', $tidA, $uidA);
$stmt->execute();
$rotated = $stmt->get_result()->fetch_assoc();
$stmt->close();
$conn->close();
expect_true($rotated !== null && !password_verify($secretA, (string)$rotated['token_hash']), 'rotation retires the presented secret');

// A wrong secret for a known token id revokes every token for that user.
$conn = db();
$conn->query('UPDATE remember_me_tokens SET last_used_at = DATE_SUB(UTC_TIMESTAMP(), INTERVAL 2 HOUR) WHERE user_id = ' . $userId);
$conn->close();
$_COOKIE[REMEMBER_COOKIE] = $userId . ':' . $tidA . ':' . str_repeat('0', 64);
$_SESSION = [];
ensure_session();
expect_same($_SESSION['user_id'] ?? null, null, 'forged secret yields no session');
$conn = db();
$remaining = (int)$conn->query('SELECT COUNT(*) FROM remember_me_tokens WHERE user_id = ' . $userId)->fetch_row()[0];
$conn->close();
expect_same($remaining, 0, 'token mismatch revokes every token for the user');

// Deleting the user cascades the tokens.
$conn = db();
$conn->query("INSERT INTO user_accounts (first_name, last_name, grad_month, grad_year, email, hash_pass) VALUES ('Gone', 'Soon', 5, 2027, 'remember.me.gone@buffalo.edu', 'x')");
$leaver = (int)$conn->insert_id;
$conn->close();
issue_remember_cookie($leaver);
$conn = db();
$conn->query('DELETE FROM user_accounts WHERE user_id = ' . $leaver);
$orphans = (int)$conn->query('SELECT COUNT(*) FROM remember_me_tokens WHERE user_id = ' . $leaver)->fetch_row()[0];
$conn->close();
expect_same($orphans, 0, 'deleting the user removes its tokens');

$conn = db();
$conn->query('DROP DATABASE `' . $scratch . '`');
$conn->close();
$admin->close();
if ($originalDbName === false) {
    putenv('DB_NAME');
} else {
    putenv('DB_NAME=' . $originalDbName);
}

echo "PASS: {$checks} remember-me checks\n";
