-- Marketplace listings. photos is a JSON list of /images/... paths; categories a JSON list of names.
-- Sold has two coupled columns: item_status='Sold' AND sold=1 (both set together by
-- purchase completion; manual set_item_status sets sold=1 with NULL final_price/sold_to,
-- purchase completion fills final_price/sold_to/date_sold). Readers must check both.
-- Canonical final price fallback: confirm.final_price -> scheduled.negotiated_price /
-- payment_amount_cents -> INVENTORY.final_price (see confirm_purchases/helpers.php).
CREATE TABLE INVENTORY (
  product_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  title VARCHAR(255) NOT NULL,
  categories JSON DEFAULT NULL,
  item_location VARCHAR(100) DEFAULT NULL,
  item_condition VARCHAR(100) DEFAULT NULL,
  description TEXT DEFAULT NULL,
  photos JSON DEFAULT NULL,
  listing_price FLOAT DEFAULT 0,
  item_status ENUM('Active','Pending','Draft','Sold') NOT NULL DEFAULT 'Active',
  trades BOOLEAN DEFAULT FALSE,
  price_nego BOOLEAN DEFAULT FALSE,
  date_listed DATE DEFAULT (CURRENT_DATE),
  seller_id BIGINT UNSIGNED NOT NULL,
  sold BOOLEAN DEFAULT FALSE,
  final_price FLOAT DEFAULT NULL,
  date_sold DATE DEFAULT NULL,
  sold_to BIGINT UNSIGNED DEFAULT NULL,
  wishlisted INT UNSIGNED NOT NULL DEFAULT 0,
  view_count INT UNSIGNED NOT NULL DEFAULT 0,

  PRIMARY KEY (product_id),
  INDEX idx_seller_id (seller_id),
  INDEX idx_sold_to (sold_to),
  INDEX idx_sold (sold),
  INDEX idx_item_status (item_status),
  INDEX idx_date_listed (date_listed)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
