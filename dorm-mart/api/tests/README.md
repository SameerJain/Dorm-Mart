# Backend tests

This folder is blocked from direct HTTP access (see `router.php`'s `$blockedDirs`
and the local `.htaccess`) — everything here runs from the command line only.

## Automated (no setup required)

Run with `npm run test:backend`, or individually (ten scripts):

- `adversarial_validation_test.php` — boundary/validation checks for request helpers,
  image upload, and payment helpers.
- `login_location_test.php` — IP scope detection and location lookup/caching.
- `promotional_digest_test.php` — promo email send-window and eligibility logic.
- `helpers_unit_test.php` — phone normalization, HTTP byte-range parsing for media,
  signed unsubscribe tokens, and the promotional digest email package.
- `media_metadata_test.php` — location data removed from new videos and animated WebP
  photos, and the `clean_stored_media.php` cleanup of files already stored.
- `profanity_test.php` — the chat profanity filter: look-alike characters, stretched
  letters, separators, word endings, no false positives inside other words, and
  large word lists split across several regexes.
- `schedule_proposal_test.php` — the Scheduled Purchase proposal rules in
  `scheduled_purchases/proposal.php` (meeting window, price, trade, meet location)
  at their exact edges, with a fixed clock.
- `schema_sync_test.php` — the declarative `schema/` parser and diff. Its
  scratch-database section runs only with a local database; without one the
  output says `SKIPPED`.
- `browser_push_crypto_test.php` — real Web Push encryption and signing against a
  mocked HTTP client, with no external delivery.
- `remember_me_tokens_test.php` — per-device cookie parsing, idle/absolute session
  timeouts, and (with a local database) token issue, rotation and revocation.

## Needs a local database

Run with `npm run test:backend:integration`. Each creates and drops its own
randomly named database, starts a private `php -S`, never sends email, and refuses
non-local hosts. The shared setup is `support/integration_harness.php`; set
`HARNESS_KEEP_LOG=1` to keep the server's PHP error log after a failure.

- `schema_sync_test.php` — runs again here so the full `schema/` directory is
  built and converged on a real database.
- `database_migrations_test.php` — fixture resets leave real users and table
  sizes alone. Fails without a local database.
- `purchase_lifecycle_test.php` — schedule/confirm/relist/cancel, reviews, listing
  edits, account deletion and bans.
- `card_acceptance_test.php` — the acceptance tests from the closed Scrum Board
  cards, turned into adversarial API checks (one block per card number).
- `mock_payment_test.php` — demo-mode checkout, double-submit safety, refunds,
  earnings exclusion, and access rules with no Stripe keys and no money moving.
- `recent_searches_test.php` — private account history, newest-ten ordering,
  deduplication, CSRF, clearing, session persistence, and account-deletion cleanup.
- `browser_push_test.php` — subscriptions, privacy, transaction-safe queueing, delivery retries, and logout; uses a fake sender and never contacts a push service.
- `card127_161_verify_test.php` — wishlist notifications (deleted, price-drop, sold) and promotional digest eligibility/unsubscribe behavior.
- `stale_listing_test.php` — one reminder for an inactive listing with no interest; recent, sold, and interested listings stay quiet.
- `input_fuzz_test.php` — malformed-type fuzz over the same harness. Takes minutes; set `FUZZ_PART=1/4` to `4/4` to run it as four parallel processes.
