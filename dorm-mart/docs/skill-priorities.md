# Skill and prompt priorities

The uploaded Good Prompts collection is a menu, not a checklist. Running all 59 prompts would duplicate work, create noisy findings, and invite unsafe changes. For Dorm Mart, use this order and require evidence before editing code.

## Highest value for fewer lines and faster execution

For the home feed, start with three checks. Measure a signed-in reload, compare the fields returned with what the cards render, and check that saved badges agree with the wishlist. Use the same account and listings across runs. Count the feed and category requests separately from chat polling. See [Home feed and recommendations](PROJECT_HANDOFF.md#home-feed-and-recommendations).

1. **Full project audit / delete half the codebase** — read-only first; delete only code proven unused by repository searches and tests.
2. **Refactor codebase for readability and proper scope** — merge repeated helpers and remove wrappers, while preserving existing user flows.
3. **Find accidentally quadratic code** — inspect feed, search, wishlist, chat, and moderation paths for repeated scans over growing lists.
4. **Remove unnecessary sequential async calls** — parallelize only independent frontend requests; keep ordering for writes and dependent reads.
5. **Find missing indexes, N+1 queries, and full table scans** — inspect PHP routes and SQL together, then verify with query plans before adding indexes.
6. **Measure and improve core-flow speed** — baseline login, home feed, item details, chat, and search before changing implementation.
7. **Shrink the JavaScript bundle and improve LCP** — use the existing Vite build output to target measured large or eagerly loaded modules.
8. **Turn repeated code critiques into lint rules** — encode recurring, objective problems in ESLint or Oxlint instead of adding more agent prose.

## Correctness gates before optimization

Run the state-machine, invariant, single-source-of-truth, fixed-bug-to-property-test, and end-to-end-proof prompts as focused audits. They are useful gates, but they should not become a broad rewrite without a confirmed defect.

## Lower priority or out of scope for this repository

- Browser-width, touch, slow-network, layout-shift, and first-user prompts need a running browser session and should be a separate QA pass.
- Cloudflare security, post-quantum crypto, third-party JavaScript, and live-domain due diligence need deployment or external-account evidence.
- Machine cleanup, transcript-cost audits, and account/software cleanup are not repo changes and should not run from this task.

## AI linting rules to adopt

Prefer deterministic checks over another instruction to an AI reviewer:

- Keep ESLint for the current React rules and add only rules with a demonstrated recurring failure.
- Trial Oxlint on JavaScript/JSX for faster CI; its current docs describe built-in ESLint-compatible rules, JavaScript plugins, and type-aware linting support. Do not replace ESLint until both tools produce an equivalent, passing result.
- Add rules for unused exports/imports, duplicate conditions, unsafe promise handling, unnecessary awaits, and accidental nested scans only when the rule has a low false-positive rate in this codebase.
- Keep PHPStan and the existing PHP checks as the backend type and safety gate; do not introduce a second PHP linter for style alone.
- Treat AI-generated code like any other change: tests, build, security checks, and human review remain required.

Sources: [Oxlint linter guide](https://oxc.void.app/docs/guide/usage/linter.html), [Oxlint type-aware linting](https://www.oxcjs.com/guide/usage/linter/type-aware.html), and [ESLint AI policy](https://eslint.org/docs/latest/contribute/ai-policy).

## Suggested execution order

1. Baseline `npm run check`, `npm test`, `npm run build`, and the backend checks.
2. Audit and document confirmed duplication, hot paths, and query problems.
3. Make one small refactor or performance fix at a time.
4. Re-run the affected tests and build, then review the complete diff.

No code was changed by this document. It intentionally does not promise a 2–4x reduction: that requires measured duplication and behavior-preserving tests first.
