<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/api_bootstrap.php';
require_once __DIR__ . '/../helpers/inventory.php';

init_json_endpoint('GET');

require_once __DIR__ . '/../auth/auth_handle.php';
require_once __DIR__ . '/../database/db_connect.php';

try {
    $userId = require_login();
    
    $conn = db();

    $sql = "SELECT 
                w.product_id,
                w.created_at,
                i.title,
                i.listing_price,
                i.item_status,
                i.categories,
                i.photos,
                ua.first_name,
                ua.last_name,
                ua.email
            FROM wishlist w
            INNER JOIN INVENTORY i ON w.product_id = i.product_id
            LEFT JOIN user_accounts ua ON i.seller_id = ua.user_id
            WHERE w.user_id = ? AND i.item_status = 'Active'
            ORDER BY w.created_at DESC";
    
    $stmt = $conn->prepare($sql);
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $result = $stmt->get_result();

    $items = [];
    while ($row = $result->fetch_assoc()) {
        $photos = inventory_string_list($row['photos'] ?? null);

        $items[] = [
            'product_id' => (int)$row['product_id'],
            'title' => (string)$row['title'],
            'price' => isset($row['listing_price']) ? (float)$row['listing_price'] : 0.0,
            'image_url' => $photos[0] ?? null,
            'tags' => inventory_string_list($row['categories'] ?? null),
            'seller' => inventory_display_name($row),
            'status' => $row['item_status'] ?? 'Active',
            'created_at' => $row['created_at'],
        ];
    }
    $stmt->close();

    json_response(['success' => true, 'data' => $items]);
} catch (Throwable $e) {
    error_log('get_wishlist error: ' . $e->getMessage());
    json_response(['success' => false, 'error' => 'Internal server error'], 500);
}
