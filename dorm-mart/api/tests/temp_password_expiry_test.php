<?php
declare(strict_types=1);

// SECURITY_AUDIT.md #9: the emailed sign-up password stops working after 7 days.
require __DIR__ . '/support/integration_harness.php';
harness_start('temppass', 1);

$login = fn() => api(harness_guest(), 'auth/login.php', ['email' => harness_email(1), 'password' => $password]);

$conn->query('UPDATE user_accounts SET temp_password_expires_at = DATE_ADD(NOW(), INTERVAL 1 DAY) WHERE user_id = 1');
check(ok($login()), 'a temp password still inside its window logs in');

$conn->query('UPDATE user_accounts SET temp_password_expires_at = DATE_SUB(NOW(), INTERVAL 1 MINUTE) WHERE user_id = 1');
check(error_is($login(), 401, 'Your temporary password has expired. Use Forgot Password to set a new one.'), 'an expired temp password is refused');

$conn->query('UPDATE user_accounts SET temp_password_expires_at = NULL WHERE user_id = 1');
check(ok($login()), 'a password the user set themselves never expires');

$conn->query('UPDATE user_accounts SET temp_password_expires_at = DATE_SUB(NOW(), INTERVAL 1 MINUTE) WHERE user_id = 1');
$moderatorPassword = bin2hex(random_bytes(16)) . 'Aa1!';
$moderator = proc_open([PHP_BINARY, 'api/database/create_moderator.php', harness_email(1)],
    [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $root);
fwrite($pipes[0], $moderatorPassword . PHP_EOL);
fclose($pipes[0]);
$moderatorResult = json_decode(stream_get_contents($pipes[1]), true);
fclose($pipes[1]);
$moderatorError = stream_get_contents($pipes[2]);
fclose($pipes[2]);
check(proc_close($moderator) === 0 && !empty($moderatorResult['success']), 'moderator promotion succeeds: ' . $moderatorError);
check(row('SELECT temp_password_expires_at FROM user_accounts WHERE user_id = 1')['temp_password_expires_at'] === null,
    'replacing an expired sign-up password during moderator promotion clears its expiry');
check(ok(api(harness_guest(), 'auth/login.php', ['email' => harness_email(1), 'password' => $moderatorPassword])),
    'a promoted moderator can log in with the new permanent password');

harness_finish();
