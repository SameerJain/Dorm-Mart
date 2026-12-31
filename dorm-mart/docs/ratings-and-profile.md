# Ratings and profiles

How reviews, buyer ratings and profiles work today. This replaces the team's Rating and Profile System Guide, which was deleted from Google Drive ([#274](https://github.com/SameerJain/Dorm-Mart/issues/274)). It was written from the code in December 2026, along with cards [#227](https://github.com/SameerJain/Dorm-Mart/issues/227), [#260](https://github.com/SameerJain/Dorm-Mart/issues/260) and [#261](https://github.com/SameerJain/Dorm-Mart/issues/261).

After a sale, the buyer can review the seller and the item, and the seller can rate the buyer. The two are stored and shown separately.

| | Buyer's review | Seller's rating of the buyer |
| --- | --- | --- |
| Table | `product_reviews` | `buyer_ratings` |
| Saved by | `api/reviews/submit_review.php` | `api/reviews/submit_buyer_rating.php` |
| Who can write it | The buyer who purchased the item. Sellers can't review their own items. | The seller of the item, for the buyer it was sold to |
| Stars | Two scores, one for the seller and one for the item | One score |
| Text | Required, up to 1000 characters | Optional, up to 250 characters |
| Photos and video | Up to 3 photos and 1 video | None |
| How many | One per buyer and item | One per buyer and item |

Scores run from 0.5 to 5 in half stars. A review or rating can't be edited or deleted once it's sent, and a second one for the same item is refused. The database has a unique key for both, so two submissions at the same moment can't both save.

## Where people write them

- **Buyers:** **Leave a Review** in Purchase History, on the completed purchase in Ongoing Purchases, or on the prompt in chat.
- **Sellers:** **Rate Buyer** on the sold listing in the Seller Dashboard, or on the prompt in chat.

Sending one notifies the other person and clears the sender's reminder.

## Who can see them

- **Reviews of a seller** appear on that seller's public profile with their average. The average uses the seller score, not the item score. Buyer emails are left out of the public page.
- **Every review of one item** (`get_product_reviews.php`) is only returned to the seller of that item. A buyer can read back their own review with `get_review.php`.
- **Ratings of a buyer** are private. The buyer sees their own under **Settings → My Profile → View how sellers have rated you**, and a seller can read back the ones they wrote. They don't appear on the buyer's public profile.

The averages are saved in `user_accounts.seller_rating` and `user_accounts.buyer_rating` each time a review or rating is added.

## Profiles

- **My Profile** (`api/profile/my_profile.php`) is where someone edits their picture, bio and Instagram link. Names come from sign-up and can't be changed.
- **Public profile** (`api/profile/public_profile.php`) shows the name, username, picture, bio, Instagram link, active listings, seller reviews and average rating. The username is the part of the email before the `@`.

## When something is deleted

Deleting a listing or either person's account also deletes the reviews and ratings attached to it.

## Tests

`api/tests/card_acceptance_test.php` and `api/tests/purchase_lifecycle_test.php` cover reviews and ratings over HTTP, and `api/tests/input_fuzz_test.php` sends bad input to every review endpoint. The page tests are `src/__tests__/pages/Reviews/ReviewModal.test.jsx` and `src/__tests__/pages/SellerDashboard/BuyerRatingModal.test.jsx`.
