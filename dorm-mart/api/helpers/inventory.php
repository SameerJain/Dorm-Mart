<?php
declare(strict_types=1);

if (!function_exists('inventory_seller_visible_sql')) {
    /**
     * SQL condition hiding listings whose seller is banned. A ban only blocks
     * login on its own; every query that shows listings to other users adds
     * this so a banned seller's items drop out of browse, search and profiles,
     * and come back unchanged if the ban is lifted.
     *
     * @param string $sellerColumn qualified seller id column, e.g. "i.seller_id"
     */
    function inventory_seller_visible_sql(string $sellerColumn): string
    {
        return "NOT EXISTS (SELECT 1 FROM user_accounts banned_seller"
            . " WHERE banned_seller.user_id = {$sellerColumn} AND banned_seller.is_banned = 1)";
    }
}

if (!function_exists('inventory_json_array')) {
    function inventory_json_array($value): array
    {
        if ($value === null || $value === '') {
            return [];
        }

        if (is_array($value)) {
            return $value;
        }

        $decoded = json_decode((string)$value, true);
        return json_last_error() === JSON_ERROR_NONE && is_array($decoded) ? $decoded : [];
    }
}

if (!function_exists('inventory_string_list')) {
    function inventory_string_list($value): array
    {
        return array_values(array_filter(
            inventory_json_array($value),
            static fn($item) => is_string($item) && $item !== ''
        ));
    }
}

if (!function_exists('inventory_first_photo')) {
    function inventory_first_photo($photos): ?string
    {
        foreach (inventory_json_array($photos) as $photo) {
            if (is_string($photo) && $photo !== '' && !inventory_is_video_path($photo)) {
                return $photo;
            }
            if (is_array($photo) && isset($photo['url']) && is_string($photo['url']) && $photo['url'] !== '' && !inventory_is_video_path($photo['url'])) {
                return $photo['url'];
            }
        }

        if (is_string($photos) && trim($photos) !== '') {
            json_decode($photos, true);
            if (json_last_error() === JSON_ERROR_NONE) {
                return null;
            }

            foreach (explode(',', $photos) as $photo) {
                $trimmed = trim($photo);
                if ($trimmed !== '' && !inventory_is_video_path($trimmed)) {
                    return $trimmed;
                }
            }
        }

        return null;
    }
}

if (!function_exists('inventory_is_video_path')) {
    function inventory_is_video_path(string $path): bool
    {
        $urlPath = (string)(parse_url($path, PHP_URL_PATH) ?? $path);
        return in_array(strtolower(pathinfo($urlPath, PATHINFO_EXTENSION)), ['mp4', 'webm', 'mov'], true);
    }
}

if (!function_exists('inventory_display_name')) {
    function inventory_display_name(array $row, string $fallback = 'Unknown Seller', string $firstKey = 'first_name', string $lastKey = 'last_name', ?string $emailKey = 'email'): string
    {
        $first = trim((string)($row[$firstKey] ?? ''));
        $last = trim((string)($row[$lastKey] ?? ''));
        $name = trim($first . ' ' . $last);

        if ($name !== '') {
            return $name;
        }

        if ($emailKey !== null && !empty($row[$emailKey])) {
            // Show the username, never the full address.
            return inventory_username_from_email((string)$row[$emailKey]) ?: $fallback;
        }

        return $fallback;
    }
}

if (!function_exists('inventory_username_from_email')) {
    /** The part before the @, which is what profile URLs are keyed by. */
    function inventory_username_from_email(?string $email): string
    {
        $email = trim((string)$email);
        $at = strpos($email, '@');
        return $at === false ? $email : substr($email, 0, $at);
    }
}

if (!function_exists('inventory_product_payload')) {
    function inventory_product_payload(array $row, string $sellerFallback = 'Unknown Seller', bool $preferEmailFallback = true): array
    {
        $emailKey = $preferEmailFallback ? 'email' : null;

        return [
            'product_id'     => (int)$row['product_id'],
            'title'          => $row['title'] ?? 'Untitled',
            'description'    => $row['description'] ?? '',
            'listing_price'  => $row['listing_price'] !== null ? (float)$row['listing_price'] : null,
            'tags'           => inventory_string_list($row['categories'] ?? null),
            'categories'     => $row['categories'] ?? null,
            'item_location'  => $row['item_location'] ?? '',
            'item_condition' => $row['item_condition'] ?? '',
            'photos'         => inventory_json_array($row['photos'] ?? null),
            'trades'         => (bool)$row['trades'],
            'price_nego'     => (bool)$row['price_nego'],
            'date_listed'    => $row['date_listed'] ?? null,
            'seller_id'      => isset($row['seller_id']) ? (int)$row['seller_id'] : null,
            'item_status'    => $row['item_status'] ?? 'Active',
            'sold'           => (bool)$row['sold'],
            'final_price'    => $row['final_price'] !== null ? (float)$row['final_price'] : null,
            'date_sold'      => $row['date_sold'] ?? null,
            'sold_to'        => isset($row['sold_to']) ? (int)$row['sold_to'] : null,
            'seller'         => inventory_display_name($row, $sellerFallback, 'first_name', 'last_name', $emailKey),
            // Clients link to profiles by username; the address itself is not theirs to see.
            'seller_username' => inventory_username_from_email($row['email'] ?? null),
            'created_at'     => !empty($row['date_listed']) ? ($row['date_listed'] . ' 00:00:00') : null,
        ];
    }
}

/** Today's date in Buffalo, for listing and sale dates. MySQL's CURDATE() is UTC, which is already tomorrow in the evening. */
function campus_date(DateTimeImmutable $now = new DateTimeImmutable()): string
{
    return $now->setTimezone(new DateTimeZone('America/New_York'))->format('Y-m-d');
}
