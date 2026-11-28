START TRANSACTION;
-- Seed: Story #164 recommendation behavior.
-- Purpose: gives the For You feed recorded views for the yellow buyer so the
-- ranking has behavior to learn from. Reuses existing listings and accounts,
-- so no new accounts. Depends on: 007_#274_scheduled_purchase_test_data.sql
-- (buyer account), 019_#275_scheduled_purchase_test_data.sql (listings). Safe to rerun: removes and recreates only the rows
-- below (matched by buyer plus the named listings).

SELECT user_id INTO @buyer_id
FROM user_accounts
WHERE email = 'testuserscheduleyellow@buffalo.edu'
LIMIT 1;

SELECT product_id INTO @laundry_id
FROM INVENTORY
WHERE title = 'Laundry Bag'
LIMIT 1;

SELECT product_id INTO @plant_id
FROM INVENTORY
WHERE title = 'House Plant'
LIMIT 1;

SELECT product_id INTO @heater_id
FROM INVENTORY
WHERE title = 'Small Heater'
LIMIT 1;

DELETE FROM user_listing_behavior
WHERE user_id = @buyer_id
  AND product_id IN (@laundry_id, @plant_id, @heater_id);

INSERT INTO user_listing_behavior (
  user_id,
  product_id,
  view_count
) VALUES (
  @buyer_id,
  @laundry_id,
  6
), (
  @buyer_id,
  @plant_id,
  3
), (
  @buyer_id,
  @heater_id,
  1
);

COMMIT;
