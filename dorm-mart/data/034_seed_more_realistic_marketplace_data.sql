START TRANSACTION;
-- Seed: three more realistic marketplace sellers.
-- Purpose: creates 3 seller accounts with 5 unique dorm listings each (15 total), with photos.
-- Notes: each account uses items that no other fixture lists; images live in data/test-images.

-- Password hash for "1234!" for all accounts
SET @password_hash = '$2y$10$GbrdUE1/URrVdrSoa83d1OMfNWeJAuuzyEU4UvMMANKeub4./C.UO';

-- Re-running migrate_data.php leaves chat rows pointing at these users; allow cleanup without FK errors.
SET SESSION foreign_key_checks = 0;

-- ============================================
-- ACCOUNT 1: Danielle Okafor
-- ============================================
DELETE FROM user_accounts WHERE email = 'danielleokafor@buffalo.edu';

INSERT INTO user_accounts (
  first_name,
  last_name,
  grad_month,
  grad_year,
  email,
  promotional,
  hash_pass,
  hash_auth,
  seller,
  theme
) VALUES (
  'Danielle',
  'Okafor',
  5,
  2027,
  'danielleokafor@buffalo.edu',
  0,
  @password_hash,
  NULL,
  1,
  0
);

SET @danielle_id = LAST_INSERT_ID();

-- Item 1: Yoga Mat
DELETE FROM INVENTORY WHERE title = 'Yoga Mat' AND seller_id = @danielle_id;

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
  'Yoga Mat',
  JSON_ARRAY('Health', 'Dorm Essentials'),
  'Ellicott',
  'Like New',
  'Selling my yoga mat because I switched to pilates and never use it anymore. It has been rolled up in my closet for most of the year, so the surface is clean with no tears, flaking, or weird smells. Grippy enough for stretching and floor work, and it wipes down easily. This is the mat only, no carrying strap. The pink color is a little brighter in person than it looks in the photo. $25, open to a lower offer or a trade for a resistance band set. Can meet on campus, and it rolls up small enough to carry under one arm.',
  JSON_ARRAY(
    '/images/yoga-mat-product-image.jpg'
  ),
  25.00,
  'Active',
  1,
  1,
  CURDATE(),
  @danielle_id,
  0
);

-- Item 2: Table Fan
DELETE FROM INVENTORY WHERE title = 'Table Fan' AND seller_id = @danielle_id;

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
  'Table Fan',
  JSON_ARRAY('Electronics', 'Utility'),
  'North Campus',
  'Good',
  'Small blue desk fan that I used on my desk for one semester before my room got a ceiling fan. It tilts up and down, the blades spin without wobbling, and the low setting is quiet enough to sleep next to. The cage has a couple of scuffs from moving and there is some dust in the corners that I haven''t fully gotten out, but nothing is cracked and the cord is undamaged. Two speeds, no remote or timer. $22, open to offers. Easy to carry, and I can meet on campus or near the dorms.',
  JSON_ARRAY(
    '/images/tabletop-fan-product-image.jpg'
  ),
  22.00,
  'Active',
  0,
  1,
  CURDATE(),
  @danielle_id,
  0
);

-- Item 3: Wireless Earbuds
DELETE FROM INVENTORY WHERE title = 'Wireless Earbuds' AND seller_id = @danielle_id;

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
  'Wireless Earbuds',
  JSON_ARRAY('Electronics', 'Digital'),
  'South Campus',
  'Excellent',
  'White wireless earbuds with the charging case, selling because I switched to over-ear headphones and these have just been sitting in my bag. Both earbuds connect, charge, and play in both ears, and the case still snaps shut with no loose hinge. Battery life is shorter than when they were new, which is why they''re priced low; expect a few hours per charge, not an all-day listen. I don''t have the original box or spare ear tips anymore, just the case and the tips that are on them. $55, open to a reasonable offer. Can meet on campus and you''re welcome to test them first.',
  JSON_ARRAY(
    '/images/wireless-earbuds-product-image.jpg',
    '/images/wireless-earbuds-product-image-2.jpg'
  ),
  55.00,
  'Active',
  0,
  1,
  CURDATE(),
  @danielle_id,
  0
);

-- Item 4: Electric Kettle
DELETE FROM INVENTORY WHERE title = 'Electric Kettle' AND seller_id = @danielle_id;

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
  'Electric Kettle',
  JSON_ARRAY('Kitchen', 'Dorm Essentials'),
  'Ellicott',
  'Like New',
  'Glass electric kettle with black trim, used it for tea and ramen all last year and it still boils fast with no leaks or weird noises. The lid opens and closes properly, the handle stays cool, and the base and cord are both included. A few light water spots on the outside that wipe off, no cracks or chips. It holds about a liter, which is enough for two mugs, and the auto shutoff still works. Selling because I moved into a place with a stovetop kettle. $30, open to offers. Not tiny, so plan to carry it upright.',
  JSON_ARRAY(
    '/images/electric-kettle-product-image.jpg',
    '/images/electric-kettle-product-image-2.jpg'
  ),
  30.00,
  'Active',
  0,
  1,
  CURDATE(),
  @danielle_id,
  0
);

-- Item 5: Alarm Clock
DELETE FROM INVENTORY WHERE title = 'Alarm Clock' AND seller_id = @danielle_id;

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
  'Alarm Clock',
  JSON_ARRAY('Bed', 'Electronics'),
  'North Campus',
  'Excellent',
  'Black digital alarm clock with a bright, easy to read display and a dimmer button for nighttime. The alarm and snooze both work, and it keeps time fine; I just use my phone now. Small enough for a nightstand or desk, and it runs on the included power adapter. A few fingerprints on the top but no cracks or missing buttons. $10 or a trade for a decent phone stand. Easy to meet on campus and it fits in a backpack.',
  JSON_ARRAY(
    '/images/alarm-clock-product-image.jpg'
  ),
  10.00,
  'Active',
  1,
  0,
  CURDATE(),
  @danielle_id,
  0
);


-- ============================================
-- ACCOUNT 2: Marcus Reid
-- ============================================
DELETE FROM user_accounts WHERE email = 'marcusreid@buffalo.edu';

INSERT INTO user_accounts (
  first_name,
  last_name,
  grad_month,
  grad_year,
  email,
  promotional,
  hash_pass,
  hash_auth,
  seller,
  theme
) VALUES (
  'Marcus',
  'Reid',
  12,
  2026,
  'marcusreid@buffalo.edu',
  0,
  @password_hash,
  NULL,
  1,
  0
);

SET @marcus_id = LAST_INSERT_ID();

-- Item 6: Cast Iron Skillet
DELETE FROM INVENTORY WHERE title = 'Cast Iron Skillet' AND seller_id = @marcus_id;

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
  'Cast Iron Skillet',
  JSON_ARRAY('Kitchen', 'Food'),
  'South Campus',
  'Good',
  'Older Griswold cast iron skillet with a smooth cooking surface that is well seasoned and has no rust, pitting, or cracks. The outside has honest wear and the bottom shows faint pan marks, but it heats evenly and holds temperature better than my nonstick pan. I''m downsizing my kitchen and already have another skillet, so this one should go to someone who will actually cook with it. No lid. $28, open to a trade for a kitchen item I''d use. It''s heavy, so meet somewhere close to where you park or bring a sturdy bag.',
  JSON_ARRAY(
    '/images/cast-iron-skillet-product-image.jpg'
  ),
  28.00,
  'Active',
  1,
  0,
  CURDATE(),
  @marcus_id,
  0
);

-- Item 7: Laundry Drying Rack
DELETE FROM INVENTORY WHERE title = 'Laundry Drying Rack' AND seller_id = @marcus_id;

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
  'Laundry Drying Rack',
  JSON_ARRAY('Dorm Essentials', 'Utility'),
  'Other',
  'Good',
  'White folding drying rack that opens into a full-size rack and folds flat enough to slide behind a door. All the bars are straight, the hinges lock, and nothing is bent or missing. I used it for sweaters and towels that I didn''t want in the dryer; the linens in the photo are just for scale and aren''t included. Selling because my new place has a dryer. It''s lightweight but bulky when open. $20, open to offers, and I can meet on campus.',
  JSON_ARRAY(
    '/images/laundry-drying-rack-product-image.jpg'
  ),
  20.00,
  'Active',
  0,
  1,
  CURDATE(),
  @marcus_id,
  0
);

-- Item 8: Bluetooth Speaker
DELETE FROM INVENTORY WHERE title = 'Bluetooth Speaker' AND seller_id = @marcus_id;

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
  'Bluetooth Speaker',
  JSON_ARRAY('Electronics', 'Digital'),
  'North Campus',
  'Good',
  'JBL GO2 portable Bluetooth speaker in blue, small enough to toss in a backpack but loud enough for a dorm room. It pairs quickly, the buttons all work, and the battery still lasts through an evening at moderate volume. The rubber flap over the ports is intact, and the body has a few scuffs on the corners but no dents or cracks. Micro USB charging cable included, not the original box. I upgraded to a bigger speaker. $20, or I''d trade for a decent desk lamp. Can meet on campus and demo it.',
  JSON_ARRAY(
    '/images/bluetooth-speaker-product-image.jpg',
    '/images/bluetooth-speaker-product-image-2.jpg'
  ),
  20.00,
  'Active',
  1,
  1,
  CURDATE(),
  @marcus_id,
  0
);

-- Item 9: Tennis Racket
DELETE FROM INVENTORY WHERE title = 'Tennis Racket' AND seller_id = @marcus_id;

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
  'Tennis Racket',
  JSON_ARRAY('Outdoors', 'Misc.'),
  'South Campus',
  'Good',
  'Adult tennis racket, used it for a couple of intramural seasons and then stopped playing. Strings are still tight with no fraying, the grip has some wear and could use a rewrap if you''re picky, and the frame has scuffs on the edges from normal play. No cracks or bends. Selling the racket only; the balls in the photo are props and aren''t included. $35, open to a trade for a pickleball paddle. Light enough to carry around campus, and I can meet near the courts.',
  JSON_ARRAY(
    '/images/tennis-racket-product-image.jpg'
  ),
  35.00,
  'Active',
  1,
  0,
  CURDATE(),
  @marcus_id,
  0
);

-- Item 10: Dumbbell Set
DELETE FROM INVENTORY WHERE title = 'Dumbbell Set' AND seller_id = @marcus_id;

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
  'Dumbbell Set',
  JSON_ARRAY('Health', 'Outdoors'),
  'Ellicott',
  'Good',
  'Pair of adjustable dumbbells with a set of plates, selling because I joined a gym and these are taking up space under my bed. The spin-lock collars thread on and off smoothly, the bars are straight, and there''s no rust or chipped plating beyond normal use. Comes with the plates shown in the photo; I don''t have the original box. They''re heavy, so I''d rather not ship them and I can meet somewhere on campus where you can park close. $40 for the pair, open to a reasonable offer.',
  JSON_ARRAY(
    '/images/dumbbell-set-product-image.jpg'
  ),
  40.00,
  'Active',
  0,
  1,
  CURDATE(),
  @marcus_id,
  0
);


-- ============================================
-- ACCOUNT 3: Vivian Chen
-- ============================================
DELETE FROM user_accounts WHERE email = 'vivianchen@buffalo.edu';

INSERT INTO user_accounts (
  first_name,
  last_name,
  grad_month,
  grad_year,
  email,
  promotional,
  hash_pass,
  hash_auth,
  seller,
  theme
) VALUES (
  'Vivian',
  'Chen',
  5,
  2026,
  'vivianchen@buffalo.edu',
  0,
  @password_hash,
  NULL,
  1,
  0
);

SET @vivian_id = LAST_INSERT_ID();

-- Item 11: Graphing Calculator
DELETE FROM INVENTORY WHERE title = 'Graphing Calculator' AND seller_id = @vivian_id;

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
  'Graphing Calculator',
  JSON_ARRAY('School', 'Electronics'),
  'North Campus',
  'Excellent',
  'TI-89 Titanium graphing calculator with the slide cover, used through two semesters of calc and stat. The screen is clear with no dead pixels or scratches, every key registers, and the cover snaps on and off properly. No battery leakage, and it has fresh batteries in it now. The cover has some scuffs from living in my backpack, but the calculator itself is clean. It does more than most classes need, but it''s great for checking work. No link cable or manual. $65, open to offers. Can meet on campus and you can test a few functions before buying.',
  JSON_ARRAY(
    '/images/graphing-calculator-product-image.jpg',
    '/images/graphing-calculator-product-image-2.jpg'
  ),
  65.00,
  'Active',
  0,
  1,
  CURDATE(),
  @vivian_id,
  0
);

-- Item 12: Jigsaw Puzzle
DELETE FROM INVENTORY WHERE title = 'Jigsaw Puzzle' AND seller_id = @vivian_id;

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
  'Jigsaw Puzzle',
  JSON_ARRAY('Games', 'Misc.'),
  'Other',
  'Like New',
  '1000-piece jigsaw puzzle of the Palace of Westminster skyline, completed once and then taken apart and bagged. All pieces are there; I counted them twice before boxing it, and none are bent or peeling. The box has a little shelf wear on the corners but closes fine. Good for a rainy weekend or a group activity, and the finished puzzle is big enough to cover a coffee table. I''m not much of a puzzle person, so it''s been sitting since. $9, or a trade for a board game. Can meet on campus.',
  JSON_ARRAY(
    '/images/jigsaw-puzzle-product-image.jpg'
  ),
  9.00,
  'Active',
  1,
  0,
  CURDATE(),
  @vivian_id,
  0
);

-- Item 13: Microwave
DELETE FROM INVENTORY WHERE title = 'Microwave' AND seller_id = @vivian_id;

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
  'Microwave',
  JSON_ARRAY('Kitchen', 'Electronics'),
  'South Campus',
  'Good',
  'White Panasonic countertop microwave, 0.7 cubic feet, used it for leftovers and oatmeal for two years. Heats evenly, the turntable spins, the door latches and seals properly, and all the buttons work. The interior wipes clean and there is some yellowing on the outside plastic that doesn''t come off, plus a few scuffs on top; no dents or rust. Selling because my new place has one built in. $40, open to offers. It''s bulky and heavy, so plan to pick it up near campus; I can help you carry it to a car.',
  JSON_ARRAY(
    '/images/microwave-product-image.jpg',
    '/images/microwave-product-image-2.jpg'
  ),
  40.00,
  'Active',
  0,
  1,
  CURDATE(),
  @vivian_id,
  0
);

-- Item 14: Office Chair
DELETE FROM INVENTORY WHERE title = 'Office Chair' AND seller_id = @vivian_id;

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
  'Office Chair',
  JSON_ARRAY('Furniture', 'Office'),
  'Ellicott',
  'Good',
  'Black mesh office chair with adjustable height and a swivel base, used at my desk for a year. The mesh back has no tears or sagging, the seat cushion holds its shape, and the gas lift still goes up and down smoothly. Wheels roll fine on hard floors and carpet. There''s some scuffing on the base from being moved and the armrests have light wear, but nothing is loose or broken. Selling because I switched to a smaller chair. $50, open to offers. It''s bulky, so meet somewhere with a car or a short walk.',
  JSON_ARRAY(
    '/images/office-chair-product-image.jpg',
    '/images/office-chair-product-image-2.jpg'
  ),
  50.00,
  'Active',
  0,
  1,
  CURDATE(),
  @vivian_id,
  0
);

-- Item 15: Mechanical Keyboard
DELETE FROM INVENTORY WHERE title = 'Mechanical Keyboard' AND seller_id = @vivian_id;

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
  'Mechanical Keyboard',
  JSON_ARRAY('Electronics', 'Gaming'),
  'North Campus',
  'Like New',
  'Lingbao mechanical gaming keyboard with a white case and black keycaps, used for about six months before I switched to a smaller board. Every key registers, the RGB backlight works, and the cable is included. Keycaps have no shine or missing letters, and the switches are consistent with no chatter. There''s some dust between the keys that I haven''t fully cleaned. It''s a full-size board, so it needs a decent amount of desk width. No box or spare keycaps. $45, open to offers. Can meet on campus.',
  JSON_ARRAY(
    '/images/mechanical-keyboard-product-image.jpg'
  ),
  45.00,
  'Active',
  0,
  1,
  CURDATE(),
  @vivian_id,
  0
);

SET SESSION foreign_key_checks = 1;
COMMIT;
