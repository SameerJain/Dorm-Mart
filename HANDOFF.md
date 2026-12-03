# Handoff: Dorm Mart pass, 2026-12-03

Everything is uncommitted. Sameer commits, pushes and opens PRs himself. Never do those yourself.

## Done
- claude-mem: the expired token was cleared from `~/.claude-mem/.env` (backup `.env.bak-20261203-expired`). OpenCode sessions now save through local Ollama (`CLAUDE_MEM_PROVIDER_BY_SOURCE`).
- 68 open scrum cards (SameerJain/Dorm-Mart project 3) rewritten in the Closed-card style and published. Originals are in `code-snippets/card-fixes/_originals-2026-12-03/`.
- Create Account, Forgot Password and Reset Password buttons are back to `bg-sky-500 hover:bg-sky-600`, matching Login and Welcome. Checked in the browser.
- `src/pages/Chat/components/MessageList.jsx`: the ImageViewer backdrop now uses `role="presentation"`, so `npm run lint:a11y` is clean. The 6 chat test suites pass.
- `web-token/jwt-library` updated from 4.2.4 to 4.3.0 (composer.lock and vendor). `composer audit` is clean and the push crypto test passes. Vendor files that only differed in line endings were restored.
- `public/sitemap.xml` now has lastmod dates.
- graphify rebuilt (2448 nodes) with a snapshot in `graphify-out/2026-12-03/`. Scheduled task `dorm-mart-graphify-weekly` runs Sundays at 9am.
- The idle timer was already shipped (card #276).
- 5 new Backlog cards for features that were built but had no card: #281 Browser Push Notifications, #282 Bot Check After Failed Logins (Turnstile), #283 Recent Searches, #284 New Sign-In Alerts, #285 Weekly Graphify Map (Task). They're labeled like their neighbours (User Story or Task). Bodies are in the scratchpad `newcards/` folder and on GitHub.
- Skipped on purpose because existing cards already cover them: remember-me (#103, #276), Stripe payouts (#230), skip link and route announcer (#229), the server-side session idle limit (#276), and the desktop seller mailto (a line on #171, change still uncommitted).

## Not done
- Full manual security audit. Only the dependency, secrets and endpoint-guard checks and a review of the uncommitted auth diff were done. Ask before any cleanup sweep.
- Time estimates per sprint for the class, from the PM's commits and PRs.
- Implementing every open card (#275 estimates about 325 h).
- Live screen reader, zoom and contrast pass (card #229, Tests 1-6).
- Leave the CleanFrame TV items alone until the TV is on.

- The new cards' manual tests haven't been run. Push needs the `PUSH_VAPID_*` variables and Turnstile needs its keys.
- `src/pages/ScheduledPurchases/MarkCompletedPage.jsx` is a 20-line placeholder page with a route. Decide whether to finish or delete it.

## Next step
Run `git diff --stat` in `dorm-mart/` and check that the vendor diff only covers jwt-library and symfony/deprecation-contracts. Then ask Sameer which of the "Not done" items to start.
