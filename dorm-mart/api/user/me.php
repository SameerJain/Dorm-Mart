<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/api_bootstrap.php';

init_json_endpoint('GET', ['ok' => false, 'error' => 'Method Not Allowed']);

try {
    require __DIR__ . '/../auth/auth_handle.php';
    require __DIR__ . '/../database/db_connect.php';

    auth_boot_session();
    $userId = require_login();

    require_once __DIR__ . '/../helpers/recommendations.php';
    json_response([
        'ok' => true,
        'interested_categories' => recommendation_interests(db(), $userId),
    ]);
} catch (Throwable $e) {
    error_log('me.php error: ' . $e->getMessage());
    json_response(['ok' => false, 'error' => 'Server error'], 500);
}
