<?php

require_once __DIR__ . '/device_history.php';
require_once __DIR__ . '/../security/transport.php';
require_once __DIR__ . '/../helpers/response.php';

const REMEMBER_COOKIE = 'remember_token';
const REMEMBER_TTL_DAYS = 7; // persistent login length
const REMEMBER_MAX_DEVICES = 10; // cap rows per user so tokens cannot grow without bound
const REMEMBER_REUSE_GRACE_SECONDS = 60; // concurrent restores present the pre-rotation secret briefly
const DEVICE_HISTORY_REFRESH_SECONDS = 300;
const SESSION_IDLE_SECONDS = 30 * 60;          // matches the client idle sign-out (useIdleTimer.js)
const SESSION_ABSOLUTE_SECONDS = 12 * 60 * 60; // hard cap on one PHP session

function auth_boot_session(): void
{
  static $booted = false;
  if ($booted) return;

  ini_set('session.use_strict_mode', '1');
  ini_set('session.cookie_httponly', '1');

  session_set_cookie_params([
    'lifetime' => 0,
    'path'     => '/',
    'secure'   => is_https_request(),
    'httponly' => true,
    'samesite' => 'Lax', // if your frontend is cross-site XHR, set 'None' + secure=true
  ]);

  if (session_status() !== PHP_SESSION_ACTIVE) session_start();
  $booted = true;
}

function regenerate_session_on_login(): void
{
  auth_boot_session();
  session_regenerate_id(true);
  // regenerate_id keeps session data, so drop the pre-login CSRF token and the
  // old timers too: an expired timer would end this login on its next request.
  unset($_SESSION['csrf_token'], $_SESSION['last_activity_at'], $_SESSION['session_started_at']);
}


/** The one place the remember-me cookie's flags are set. Pass an expiry in the past to clear it. */
function set_remember_cookie(string $value, int $expires): void
{
  setcookie(REMEMBER_COOKIE, $value, [
    'expires'  => $expires,
    'path'     => '/',
    'secure'   => is_https_request(),
    'httponly' => true,
    'samesite' => 'Lax', // see comment in auth_boot_session
  ]);
}

function remember_cookie_expiry(): int
{
  return time() + REMEMBER_TTL_DAYS * 24 * 60 * 60;
}

function issue_remember_cookie(int $userId): string
{
  require_once __DIR__ . '/../database/db_connect.php';
  $secret = bin2hex(random_bytes(32));               // 64 hex chars
  $hash  = password_hash($secret, PASSWORD_DEFAULT); // store only the hash

  $conn = db();
  $stmt = $conn->prepare('INSERT INTO remember_me_tokens (user_id, token_hash) VALUES (?, ?)');
  $stmt->bind_param('is', $userId, $hash);
  $stmt->execute();
  $tokenId = (int)$conn->insert_id;
  $stmt->close();

  // Expired rows would otherwise accumulate: one login per week per device is
  // the steady state, and anything older than the TTL can never verify again.
  $exp = $conn->prepare('DELETE FROM remember_me_tokens WHERE user_id = ? AND created_at < DATE_SUB(UTC_TIMESTAMP(), INTERVAL 7 DAY)');
  $exp->bind_param('i', $userId);
  $exp->execute();
  $exp->close();

  // Bound devices per user. The just-issued row is the newest token_id, so
  // deleting the oldest rows can never remove it.
  $cnt = $conn->prepare('SELECT COUNT(*) FROM remember_me_tokens WHERE user_id = ?');
  $cnt->bind_param('i', $userId);
  $cnt->execute();
  $total = (int)($cnt->get_result()->fetch_row()[0] ?? 0);
  $cnt->close();
  if ($total > REMEMBER_MAX_DEVICES) {
    $overflow = $total - REMEMBER_MAX_DEVICES;
    $del = $conn->prepare('DELETE FROM remember_me_tokens WHERE user_id = ? ORDER BY token_id ASC LIMIT ?');
    $del->bind_param('ii', $userId, $overflow);
    $del->execute();
    $del->close();
  }

  // Kill any pre-table single-slot token so a rolling old build cannot revive it.
  $legacy = $conn->prepare('UPDATE user_accounts SET hash_auth = NULL WHERE user_id = ?');
  $legacy->bind_param('i', $userId);
  $legacy->execute();
  $legacy->close();
  $conn->close();

  $value = $userId . ':' . $tokenId . ':' . $secret;
  set_remember_cookie($value, remember_cookie_expiry());
  return $value;
}

/** Delete every persistent token for a user. Never touches cookies: the caller may be a moderator. */
function revoke_all_remember_tokens(int $userId): void
{
  require_once __DIR__ . '/../database/db_connect.php';
  $conn = db();
  $stmt = $conn->prepare('DELETE FROM remember_me_tokens WHERE user_id = ?');
  $stmt->bind_param('i', $userId);
  $stmt->execute();
  $stmt->close();
  $legacy = $conn->prepare('UPDATE user_accounts SET hash_auth = NULL WHERE user_id = ?');
  $legacy->bind_param('i', $userId);
  $legacy->execute();
  $legacy->close();
  $conn->close();
}

/** Parse a userId:tokenId:secret cookie. Null when it is missing, legacy, or malformed. */
function parse_remember_cookie(string $value): ?array
{
  $parts = explode(':', $value, 3);
  if (count($parts) !== 3) return null;
  [$uidStr, $tokenIdStr, $secret] = $parts;
  if (!ctype_digit($uidStr) || !ctype_digit($tokenIdStr)) return null;
  if (!preg_match('/^[a-f0-9]{64}$/D', $secret)) return null;
  $userId = (int)$uidStr;
  $tokenId = (int)$tokenIdStr;
  if ($userId <= 0 || $tokenId <= 0) return null;
  return [$userId, $tokenId, $secret];
}

function clear_remember_cookie(): void
{
  if (!empty($_COOKIE[REMEMBER_COOKIE])) {
    $raw = (string)$_COOKIE[REMEMBER_COOKIE];
    $parsed = parse_remember_cookie($raw);
    require_once __DIR__ . '/../database/db_connect.php';
    $conn = db();
    if ($parsed !== null) {
      [$userId, $tokenId] = $parsed;
      $stmt = $conn->prepare('DELETE FROM remember_me_tokens WHERE token_id = ? AND user_id = ?');
      $stmt->bind_param('ii', $tokenId, $userId);
      $stmt->execute();
      $stmt->close();
    } else {
      // Legacy userId:secret cookie: no new-table row can match it, so just
      // kill the old single-slot hash and force a fresh login.
      $legacyParts = explode(':', $raw, 2);
      if (count($legacyParts) === 2 && ctype_digit($legacyParts[0])) {
        $legacyId = (int)$legacyParts[0];
        if ($legacyId > 0) {
          $legacy = $conn->prepare('UPDATE user_accounts SET hash_auth = NULL WHERE user_id = ?');
          $legacy->bind_param('i', $legacyId);
          $legacy->execute();
          $legacy->close();
        }
      }
    }
    $conn->close();
  }
  set_remember_cookie('', time() - 3600);
}

/**
 * Ensure a session exists; if not, hydrate it from the persistent cookie.
 * A presented secret that matches no current hash revokes every token for
 * that user: either the token was stolen, or the row expired and was cleaned.
 */
function ensure_session(): void
{
  auth_boot_session();
  if (!empty($_SESSION['user_id'])) {
    $now = time();
    $_SESSION['session_started_at'] ??= $now;
    $idle = $now - (int)($_SESSION['last_activity_at'] ?? $now);
    $age = $now - (int)$_SESSION['session_started_at'];
    if ($idle <= SESSION_IDLE_SECONDS && $age <= SESSION_ABSOLUTE_SECONDS) {
      $_SESSION['last_activity_at'] = $now;
      return;
    }
    // Expired: drop only the PHP session. A remember-me cookie (below) may
    // still restore a fresh one; without it the user must log in again.
    $_SESSION = [];
    session_regenerate_id(true);
  }

  if (empty($_COOKIE[REMEMBER_COOKIE])) return;
  $parsed = parse_remember_cookie((string)$_COOKIE[REMEMBER_COOKIE]);
  if ($parsed === null) {
    // Legacy or malformed: kill the old single-slot hash if there is one and stop.
    clear_remember_cookie();
    return;
  }
  [$uid, $tokenId, $secret] = $parsed;

  require_once __DIR__ . '/../database/db_connect.php';
  $conn = db();
  $stmt = $conn->prepare(
    'SELECT rtm.token_hash, rtm.prev_token_hash, rtm.created_at, rtm.last_used_at, ua.auth_version
       FROM remember_me_tokens rtm
       JOIN user_accounts ua ON ua.user_id = rtm.user_id
      WHERE rtm.token_id = ? AND rtm.user_id = ?
      LIMIT 1'
  );
  $stmt->bind_param('ii', $tokenId, $uid);
  $stmt->execute();
  $row = $stmt->get_result()->fetch_assoc();
  $stmt->close();
  if (!$row) {
    $conn->close();
    set_remember_cookie('', time() - 3600);
    return;
  }

  $createdAt = strtotime((string)($row['created_at'] ?? ''));
  if ($createdAt === false || $createdAt < time() - REMEMBER_TTL_DAYS * 86400) {
    $del = $conn->prepare('DELETE FROM remember_me_tokens WHERE token_id = ? AND user_id = ?');
    $del->bind_param('ii', $tokenId, $uid);
    $del->execute();
    $del->close();
    $conn->close();
    set_remember_cookie('', time() - 3600);
    return;
  }

  $hash = (string)($row['token_hash'] ?? '');
  $isCurrent = $hash !== '' && password_verify($secret, $hash);
  if (!$isCurrent) {
    // Another tab may have rotated the secret a moment ago, or a reload may have
    // dropped the response with the new cookie. The previous secret still signs
    // in briefly. An older one is refused, but its reply must not wipe the new cookie.
    $lastUsed = strtotime((string)($row['last_used_at'] ?? ''));
    $inGrace = $lastUsed !== false && time() - $lastUsed < REMEMBER_REUSE_GRACE_SECONDS;
    $isPrevious = $inGrace && password_verify($secret, (string)($row['prev_token_hash'] ?? ''));
    if ($inGrace && !$isPrevious) {
      $conn->close();
      return;
    }
  }
  if (!$isCurrent && !$isPrevious) {
    $del = $conn->prepare('DELETE FROM remember_me_tokens WHERE user_id = ?');
    $del->bind_param('i', $uid);
    $del->execute();
    $del->close();
    $conn->close();
    error_log('remember-me token mismatch for user_id ' . $uid . '; all persistent tokens revoked');
    set_remember_cookie('', time() - 3600);
    return;
  }

  session_regenerate_id(true);
  unset($_SESSION['csrf_token']);
  $_SESSION['user_id'] = $uid;
  $_SESSION['auth_version'] = (int)$row['auth_version'];
  claim_or_record_login_device($uid);
  if (!$isCurrent) {
    $conn->close();
    return;
  }

  $newSecret = bin2hex(random_bytes(32));
  $newHash  = password_hash($newSecret, PASSWORD_DEFAULT);
  // Rotate only if nobody else has since the verify above. A concurrent restore
  // that already rotated keeps its cookie; this request still gets its session
  // but must not send a token whose hash is about to be overwritten.
  $upd = $conn->prepare('UPDATE remember_me_tokens SET prev_token_hash = token_hash, token_hash = ?, last_used_at = UTC_TIMESTAMP() WHERE token_id = ? AND user_id = ? AND token_hash = ?');
  $upd->bind_param('siis', $newHash, $tokenId, $uid, $hash);
  $upd->execute();
  $rotated = $upd->affected_rows === 1;
  $upd->close();
  $conn->close();
  if (!$rotated) return;

  set_remember_cookie($uid . ':' . $tokenId . ':' . $newSecret, remember_cookie_expiry());
}

/**
 * Send an auth failure in the shape clients expect, then stop.
 *
 * @return never
 */
function auth_reject(int $status, string $error, array $extra = []): void
{
  json_response(['ok' => false, 'success' => false, 'error' => $error] + $extra, $status);
}

/** Require auth (calls ensure_session) */
function require_login(): int
{
  ensure_session();
  if (empty($_SESSION['user_id'])) {
    auth_reject(401, 'Not authenticated');
  }
  $userId = (int) $_SESSION['user_id'];
  $account = auth_account($userId);
  if (!$account || !isset($_SESSION['auth_version'])
      || (int)$_SESSION['auth_version'] !== (int)$account['auth_version']) {
    logout_destroy_session();
    auth_reject(401, 'Not authenticated');
  }
  if ((int)$account['is_banned'] === 1) {
    logout_destroy_session();
    auth_reject(403, 'Account suspended');
  }
  $lastTouched = (int)($_SESSION['device_history_touched_at'] ?? 0);
  if (time() - $lastTouched >= DEVICE_HISTORY_REFRESH_SECONDS) {
    record_login_device($userId);
  }
  return $userId;
}

function auth_account(int $userId): ?array
{
  static $accounts = [];
  if (array_key_exists($userId, $accounts)) return $accounts[$userId];

  require_once __DIR__ . '/../database/db_connect.php';
  $conn = db();
  $stmt = $conn->prepare('SELECT user_id, role, is_banned, auth_version FROM user_accounts WHERE user_id = ? LIMIT 1');
  $stmt->bind_param('i', $userId);
  $stmt->execute();
  $account = $stmt->get_result()->fetch_assoc() ?: null;
  $stmt->close();
  $conn->close();
  $accounts[$userId] = $account;
  return $account;
}

function require_moderator(): int
{
  $userId = require_login();
  $account = auth_account($userId);
  if (($account['role'] ?? 'user') !== 'moderator') {
    auth_reject(403, 'Moderator access required');
  }
  return $userId;
}

/** Destroy session + clear persistent cookie */
function logout_destroy_session(): void
{
  auth_boot_session();
  $uid = $_SESSION['user_id'] ?? null;

  if ($uid) {
    mark_login_device_signed_out((int)$uid);
  }

  $_SESSION = [];
  $params = session_get_cookie_params();
  setcookie(session_name(), '', [
    'expires'  => time() - 42000,
    'path'     => $params['path'] ?? '/',
    'domain'   => $params['domain'] ?? '',
    'secure'   => (bool)($params['secure'] ?? false),
    'httponly' => (bool)($params['httponly'] ?? true),
    'samesite' => 'Lax',
  ]);
  session_destroy();

  // Per-device: logging out on this browser leaves other devices signed in.
  // Password changes, bans, and resets revoke everywhere via revoke_all_remember_tokens().
  clear_remember_cookie();
}


/**
 * Generate or retrieve CSRF token from session
 * @return string CSRF token (64-character hex string)
 */
function generate_csrf_token(): string {
  auth_boot_session();
  
  if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
  }
  return $_SESSION['csrf_token'];
}

/**
 * Timing-safe compare against the session token.
 */
function validate_csrf_token(string $token): bool {
  auth_boot_session();
  
  if (!isset($_SESSION['csrf_token'])) {
    return false;
  }
  
  return hash_equals($_SESSION['csrf_token'], $token);
}

function require_csrf_token($token): void {
  if (!is_string($token) || $token === '' || !validate_csrf_token($token)) {
    auth_reject(403, 'CSRF token validation failed', ['code' => 'csrf_invalid']);
  }
}
