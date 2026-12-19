# Handoff: Dorm Mart pass, 2026-12-03

Tree is clean at `a46a2503` ("Tab title dots, lighter buttons, jwt-lib fix"). Sameer commits, pushes and opens PRs himself. Never do those yourself.

## Done
- claude-mem: the expired token was cleared from `~/.claude-mem/.env` (backup `.env.bak-20261203-expired`). OpenCode sessions now save through local Ollama (`CLAUDE_MEM_PROVIDER_BY_SOURCE`).
- 68 open cards were rewritten in the Closed-card style and published on 2026-12-03 (originals in `code-snippets/card-fixes/_originals-2026-12-03/`). Then 15 thin cards (35, 129, 130, 133, 138, 140, 141, 153, 154, 155, 159, 162, 200, 233, 262) were rewritten from `code-snippets/card-fixes/rewrite-2026-12-03/` and published by body edit; all 15 are live. 11 Backlog cards (22, 125, 206, 230, 231, 232, 251, 259, 260, 261, 263) still sent testers to the retired course server; they now use `http://localhost:3000/#/login` plus the standard "Before testing" line (pre-edit bodies in `code-snippets/card-fixes/_pre-localurl-2026-12-03/`). No card changed column.
- Create Account, Forgot Password and Reset Password buttons are back to `bg-sky-500 hover:bg-sky-600`, matching Login and Welcome. Checked in the browser.
- `src/pages/Chat/components/MessageList.jsx`: the ImageViewer backdrop now uses `role="presentation"`, so `npm run lint:a11y` is clean. The 6 chat test suites pass.
- `web-token/jwt-library` updated from 4.2.4 to 4.3.0 (composer.lock and vendor). `composer audit` is clean and the push crypto test passes. Vendor files that only differed in line endings were restored.
- `public/sitemap.xml` now has lastmod dates.
- graphify rebuilt (2448 nodes) with a snapshot in `graphify-out/2026-12-03/`. Scheduled task `dorm-mart-graphify-weekly` runs Sundays at 9am.
- The idle timer was already shipped (card #276).
- 5 new Backlog cards for features that were built but had no card: #281 Browser Push Notifications, #282 Bot Check After Failed Logins (Turnstile), #283 Recent Searches, #284 New Sign-In Alerts, #285 Weekly Graphify Map (Task). They're labeled like their neighbours (User Story or Task). Bodies are in the scratchpad `newcards/` folder and on GitHub.
- Skipped on purpose because existing cards already cover them: remember-me (#103, #276), Stripe payouts (#230), skip link and route announcer (#229), the server-side session idle limit (#276), and the desktop seller mailto (a line on #171).

## Not done
- Security: `SECURITY_AUDIT.md` 1-8 shipped earlier. #9 FIXED 2026-12-03 (uncommitted): the emailed sign-up password expires after 7 days (`temp_password_expires_at`, login check, cleared on change/reset, email line, `api/tests/temp_password_expiry_test.php`; local DB synced). #10 needs nothing (SameSite=Lax). #11-#15 left as documented. `npm audit fix` bumped dev-only ws/terser; npm and composer audits clean; 836 jest tests, backend tests and build pass. Still not done: a line-by-line manual audit of every endpoint.
- Per-sprint time estimates: done in `dorm-mart/docs/sprint-time-estimates.md` (sprint dates are inferred; fix them from the course calendar if they differ).
- Implementing every open card (#275 estimates about 325 h; revised ~130 h, most already built).
- Live screen reader, zoom and contrast pass (card #229, Tests 1-6).
- Leave the CleanFrame TV items alone until the TV is on.

- The new cards' manual tests haven't been run. Push needs the `PUSH_VAPID_*` variables and Turnstile needs its keys.
- `src/pages/ScheduledPurchases/MarkCompletedPage.jsx` is a 20-line placeholder page with a route. User said "idk" — still undecided.

## Next step
Pick from "Not done". Issue #5 is open but not on the board and still has the old damaged body; it was left alone.

## PC cleanup (not Dorm Mart), 2026-12-03
- Done: Ollama on Intel iGPU (OLLAMA_IGPU_ENABLE=1, OLLAMA_FLASH_ATTENTION=1, OLLAMA_KV_CACHE_TYPE=q8_0); models qwen3:4b, qwen2.5-coder:3b, gemma3:4b, nomic-embed-text. All 6 JetBrains IDEs launch. 101 class subfolders. Downloads sorted (log: Downloads\_organize-log-2026-12-03.csv). 19 CSE368 recordings moved to Desktop\CSE368\8 - Recordings\Videos.
- Next: once the transcribe_batch.py jobs finish, move "CSE-368LR-A Artificial Intelligence_default (14).mp4" and "(2).mp4" from Downloads to that same Videos folder.
- User's call: delete stale JetBrains dirs (Local: CLion2025.3, PyCharm2025.3, IntelliJIdea2026.2; Roaming: those + PyCharm2026.2) and Downloads\_duplicates - already filed (safe to delete).
