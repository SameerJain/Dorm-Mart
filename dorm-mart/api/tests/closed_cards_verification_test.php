<?php
// Offline static verification for Closed-style cards #168, #128, #134, #131,
// #222, #152, #229, #223, #247, #224, #225, #221, #226.
// No database, no network. Fails loudly on any drift.
declare(strict_types=1);

$root = dirname(__DIR__, 2);
$failures = [];
$checks = 0;
function check(bool $cond, string $name): void {
    global $failures, $checks;
    $checks++;
    if (!$cond) $failures[] = $name;
}
function read_file(string $path): string {
    $body = @file_get_contents($path);
    if ($body === false) { global $failures; $failures[] = "unreadable $path"; return ''; }
    return $body;
}

// #168: email confirmation (not DELETE MY ACCOUNT), countdowns, buyer_ratings deletion.
$jsx = read_file($root . '/src/pages/Settings/DeleteAccount.jsx');
$php = read_file($root . '/api/auth/delete_account.php');
check(str_contains($jsx, 'Type your email'), '#168 UI asks for email');
check(!str_contains($jsx, 'DELETE MY ACCOUNT'), '#168 UI has no DELETE phrase');
check(str_contains($jsx, 'CONFIRM_DELAY_SECONDS = 5'), '#168 5s countdowns');
check(str_contains($php, 'strcasecmp($confirmation, $accountEmail'), '#168 email confirmation check');
check(str_contains($php, 'This account cannot be deleted'), '#168 protected guard');
check(str_contains($php, 'DELETE FROM buyer_ratings WHERE buyer_user_id'), '#168 buyer-ratings deleted with account');
check(str_contains($php, "sender_fname = 'Deleted User'"), '#168 anonymization');

// #128: 2FA email-based truths.
$two = read_file($root . '/api/auth/two_factor.php');
$verify = read_file($root . '/api/auth/verify_two_factor.php');
$helper = read_file($root . '/api/helpers/two_factor.php');
check(str_contains($two, "can't be turned on for this shared demo account"), '#128 protected message');
check(str_contains($two, 'Two-Factor Authentication Enabled Successfully.'), '#128 enable message');
check(str_contains($two, 'Two-Factor Authentication Disabled Successfully.'), '#128 disable message');
check(str_contains($two, 'is not enabled for this account'), '#128 disable-when-off message');
check(str_contains($helper, 'TWO_FACTOR_CODE_TTL_SECONDS = 600'), '#128 10-min code TTL');
check(str_contains($helper, 'TWO_FACTOR_MAX_ATTEMPTS = 5'), '#128 5 attempts');
check(str_contains($verify, 'clear_two_factor_challenge();') , '#128 single-use challenge cleared');

// #134: logged devices scoping.
$lh = read_file($root . '/api/auth/login_history.php');
check(str_contains($lh, 'require_login()'), '#134 require_login');
check(str_contains($lh, 'WHERE user_id = ?'), '#134 scoped to self');

// #131: no phone field; six-column select.
$ai = read_file($root . '/api/profile/account_info.php');
$aiJsx = read_file($root . '/src/pages/Settings/AccountInfoPage.jsx');
check(!str_contains(strtolower($ai), 'phone'), '#131 API has no phone');
check(!str_contains(strtolower($aiJsx), 'phone'), '#131 UI has no phone');
check(str_contains($ai, 'first_name, last_name, email, grad_month, grad_year, join_date'), '#131 six-column select');

// #222/#152: shared legal source, print button, pdfs unlinked.
$legalJs = read_file($root . '/src/pages/Legal/legalDocuments.js');
$legalJsx = read_file($root . '/src/pages/Settings/AccountInfoPage.jsx');
$legalPage = read_file($root . '/src/pages/Legal/LegalDocumentPage.jsx');
check(str_contains($legalJs, 'Privacy Policy') && str_contains($legalJs, 'Terms of Service'), '#222/#152 shared source has both docs');
check(str_contains($legalPage, 'Download or print (PDF)') && str_contains($legalPage, 'window.print()'), '#222 print button');
$src = read_file($root . '/src/pages/Settings/AccountInfoPage.jsx') . read_file($root . '/src/pages/Legal/LegalDocumentPage.jsx');
check(!str_contains($src, 'public/pdfs') && !str_contains($src, 'privacy.pdf'), '#152 pdfs unlinked from code');

// #223: rate limit before email inspection.
$ca = read_file($root . '/api/auth/create_account.php');
$rl = read_file($root . '/api/security/rate_limit.php');
check(str_contains($rl, 'ACCOUNT_CREATION_MAX_ATTEMPTS = 4'), '#223 4 attempts');
check(strpos($ca, 'consume_account_creation_attempt()') < strpos($ca, 'validate_input'), '#223 quota before inspection');

// #247: CSRF.
$auth = read_file($root . '/api/auth/auth_handle.php');
check(str_contains($auth, 'function require_csrf_token'), '#247 require_csrf_token exists');
check(str_contains(read_file($root . '/router.php'), "'tests/', 'database/', 'helpers/'"), '#247 blocked dirs');

// #221: no CodeQL workflow; only ci.yml.
$workflows = @scandir(dirname($root) . '/.github/workflows');
$names = is_array($workflows) ? implode(',', $workflows) : '';
check(!str_contains(strtolower($names), 'codeql'), '#221 no CodeQL workflow file');

// #226: reset truths.
$fp = read_file($root . '/api/auth/forgot_password.php');
$rp = read_file($root . '/api/auth/reset_password.php');
check(str_contains($fp, "INTERVAL 10 MINUTE"), '#226 10-min reset request limit');
check(str_contains($fp, '+1 hour'), '#226 1-hour link expiry');
check(str_contains($rp, 'reset_token_expires = NULL'), '#226 single-use token cleared');
check(str_contains($fp, 'is_protected'), '#226 protected seed handling');

if ($failures) {
    fwrite(STDERR, "Closed-cards verification FAILED (" . count($failures) . "/$checks):\n - " . implode("\n - ", $failures) . "\n");
    exit(1);
}
echo "Closed-cards verification passed: $checks checks\n";
