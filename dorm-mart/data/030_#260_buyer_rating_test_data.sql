START TRANSACTION;
-- Seed: Story #260/#261/#227 sold listing plus the seller-to-buyer rating.
-- Purpose: gives the buyer-rating flow a completed purchase to rate and a
-- rating for "How Sellers Rated You" to display. Reuses the schedulered /
-- scheduleyellow pair, so no new accounts. Depends on:
-- 007_#274_scheduled_purchase_test_data.sql (both accounts). Safe to rerun: removes and
-- recreates only the listing, purchase row, and rating below.

SELECT user_id INTO @seller_id
FROM user_accounts
WHERE email = 'testuserschedulered@buffalo.edu'
LIMIT 1;

SELECT user_id INTO @buyer_id
FROM user_accounts
WHERE email = 'testuserscheduleyellow@buffalo.edu'
LIMIT 1;

DELETE FROM buyer_ratings
WHERE seller_user_id = @seller_id
  AND buyer_user_id = @buyer_id;

DELETE FROM purchased_items
WHERE buyer_user_id = @buyer_id
  AND seller_user_id = @seller_id
  AND title = 'Desk Lamp - Warm Bulb';

DELETE FROM INVENTORY
WHERE title = 'Desk Lamp - Warm Bulb';

INSERT INTO INVENTORY (
  title,
  categories,
  item_location,
  item_condition,
  description,
  photos,
  listing_price,
  item_status,
  trades,
  price_nego,
  date_listed,
  date_sold,
  seller_id,
  sold,
  sold_to
) VALUES (
  'Desk Lamp - Warm Bulb',
  JSON_ARRAY('Decor', 'Dorm Essentials'),
  'North Campus',
  'Like New',
  'Desk lamp with a warm bulb, works on both brightness settings. Selling because my room already has overhead lighting I actually use.',
  JSON_ARRAY(
    '/images/desk-lamp-product-image.jpg',
    '/images/desk-lamp-product-image-2.jpg'
  ),
  18.00,
  'Sold',
  0,
  0,
  CURDATE() - INTERVAL 20 DAY,
  CURDATE() - INTERVAL 2 DAY,
  @seller_id,
  1,
  @buyer_id
);

SELECT product_id INTO @product_id
FROM INVENTORY
WHERE title = 'Desk Lamp - Warm Bulb'
LIMIT 1;

INSERT INTO purchased_items (
  title,
  sold_by,
  transacted_at,
  buyer_user_id,
  seller_user_id,
  image_url
) VALUES (
  'Desk Lamp - Warm Bulb',
  'testuserschedulered@buffalo.edu',
  NOW() - INTERVAL 2 DAY,
  @buyer_id,
  @seller_id,
  '/images/desk-lamp-product-image.jpg'
);

INSERT INTO buyer_ratings (
  product_id,
  seller_user_id,
  buyer_user_id,
  rating,
  review_text
) VALUES (
  @product_id,
  @seller_id,
  @buyer_id,
  4.5,
  'Met on time in the dorm lobby and the lamp works as described.'
);

COMMIT;
