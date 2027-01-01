START TRANSACTION;
-- Seed: Story #134 logged-devices history.
-- Purpose: gives the Logged Devices page three sessions to show: the current
-- desktop login plus two older device logins, one signed out. Reuses the
-- schedulered account, so no new accounts. Depends on:
-- 007_#274_scheduled_purchase_test_data.sql (account). Safe to rerun: removes and
-- recreates only the three session rows below (matched by session hash).

SELECT user_id INTO @user_id
FROM user_accounts
WHERE email = 'testuserschedulered@buffalo.edu'
LIMIT 1;

DELETE FROM login_history
WHERE user_id = @user_id
  AND session_hash IN (
    'aa01bb23cc45dd67ee89f00123456789abcdef0123456789abcdef01234567',
    'bb12cc34dd56ee78f902abcdeff00123456789abcdef0123456789abcdef01',
    'cc23dd45ee67f809a013bcdeff0123456789abcdef0123456789abcdef0123'
  );

INSERT INTO login_history (
  user_id,
  session_hash,
  device_type,
  browser,
  operating_system,
  user_agent,
  ip_address,
  location,
  logged_in_at,
  last_seen_at,
  signed_out_at
) VALUES (
  @user_id,
  'aa01bb23cc45dd67ee89f00123456789abcdef0123456789abcdef01234567',
  'desktop',
  'Chrome',
  'Windows 11',
  'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/120 Safari/537.36',
  '127.0.0.1',
  'Local test login',
  NOW() - INTERVAL 1 DAY,
  NOW(),
  NULL
), (
  @user_id,
  'bb12cc34dd56ee78f902abcdeff00123456789abcdef0123456789abcdef01',
  'mobile',
  'Safari',
  'iOS 17',
  'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 Version/17.0 Mobile/15E148 Safari/604.1',
  '127.0.0.1',
  'Local test login',
  NOW() - INTERVAL 9 DAY,
  NOW() - INTERVAL 9 DAY,
  NOW() - INTERVAL 8 DAY
), (
  @user_id,
  'cc23dd45ee67f809a013bcdeff0123456789abcdef0123456789abcdef0123',
  'desktop',
  'Firefox',
  'Windows 11',
  'Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:121.0) Gecko/20100101 Firefox/121.0',
  '127.0.0.1',
  'Local test login',
  NOW() - INTERVAL 30 DAY,
  NOW() - INTERVAL 29 DAY,
  NOW() - INTERVAL 29 DAY
);

COMMIT;
