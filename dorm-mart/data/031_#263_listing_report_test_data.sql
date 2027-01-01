START TRANSACTION;
-- Seed: Story #263/#251 open listing report plus the reported listing.
-- Purpose: gives the report-listing flow and the moderator queue one open
-- report to act on, and the safety summary something to count. Reuses the
-- schedulered seller and the chatuser1 reporter, so no new accounts.
-- Depends on: 007_#274_scheduled_purchase_test_data.sql (seller account),
-- 027_create_chat_test_user_&_conversation.sql (reporter account).
-- Safe to rerun: removes and recreates only the listing and report below.

SELECT user_id INTO @seller_id
FROM user_accounts
WHERE email = 'testuserschedulered@buffalo.edu'
LIMIT 1;

SELECT user_id INTO @reporter_id
FROM user_accounts
WHERE email = 'chatuser1@buffalo.edu'
LIMIT 1;

DELETE FROM listing_reports
WHERE seller_id = @seller_id
  AND reporter_id = @reporter_id;

DELETE FROM INVENTORY
WHERE title = 'Reportable Blue Bottle';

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
  seller_id,
  sold
) VALUES (
  'Reportable Blue Bottle',
  JSON_ARRAY('Dorm Essentials'),
  'North Campus',
  'Like New',
  'Blue water bottle, barely used. Photos show the exact bottle you get.',
  JSON_ARRAY(
    '/images/blue-water-bottle.jpg',
    '/images/blue-water-bottle-2.jpg'
  ),
  5.00,
  'Active',
  0,
  1,
  CURDATE(),
  @seller_id,
  0
);

SELECT product_id INTO @product_id
FROM INVENTORY
WHERE title = 'Reportable Blue Bottle'
LIMIT 1;

INSERT INTO listing_reports (
  product_id,
  seller_id,
  reporter_id,
  listing_title,
  reason,
  details
) VALUES (
  @product_id,
  @seller_id,
  @reporter_id,
  'Reportable Blue Bottle',
  'misleading',
  'The photos look like a different bottle than the one described at meetup.'
);

COMMIT;
