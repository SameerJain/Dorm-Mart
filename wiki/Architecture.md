# Architecture

```
Browser ──> React app (dorm-mart/src, built by Vite into dorm-mart/build)
              │  fetch /api/...
              ▼
            PHP API (dorm-mart/api)  ──>  MySQL (tables defined in dorm-mart/schema)
              │
              ├─ uploads (DATA_UPLOADS_DIR/images and /media)
              └─ email (Resend, or SMTP as a fallback)
```

In production, Apache serves both the built frontend and the PHP API from one container. Locally, Vite serves the frontend on port 3000 and forwards API calls to `php -S` on port 8080 through [`router.php`](https://github.com/SameerJain/Dorm-Mart/blob/dev/dorm-mart/router.php).

## Frontend: `dorm-mart/src`

| Folder | Contents |
| --- | --- |
| `App.jsx` | Every route. The app uses a hash router, so URLs look like `/#/app/chat`. |
| `pages/` | One folder per feature (Chat, Home, ItemDetails, ItemForms, Search, SellerDashboard, Settings, and so on), each with its own `components/` and hooks. |
| `components/` | Pieces shared across features, such as the navigation bar, dialogs, and item cards. |
| `hooks/` | Shared hooks, such as `useModalFocus` for dialog keyboard handling and `useTheme`. |
| `context/` | App-wide state, such as the logged-in user and chat polling. |
| `utils/` | API helpers. `apiClient.js` adds the CSRF token to every write request. |
| `__tests__/` | Jest tests, laid out like `src/`. |

Routes under `/app` need a logged-in user. Pages before login (welcome, login, create account, legal pages) always render in light mode.

Styling is Tailwind CSS. Dark mode works by adding the `dark` class to `<html>`.

## API: `dorm-mart/api`

Each folder is one area of the app (`auth`, `chat`, `listings`, `moderation`, `payments`, `search`, `seller_dashboard`, and so on), and each `.php` file is one endpoint. Shared code lives in `helpers/`, `security/`, and `database/`.

An endpoint generally:

1. includes `helpers/api_bootstrap.php` and calls `init_json_endpoint('POST')` (or `'GET'`), which sets the security headers and CORS and rejects other HTTP methods
2. checks the session with `require_login()` (and the user's role, for moderation endpoints)
3. checks the CSRF token with `require_csrf_token()` on writes, and validates the input
4. runs prepared statements against the database
5. returns JSON

`npm run check` includes `check:endpoint-guards`, which fails if an endpoint skips the guards it needs.

## Chat and notifications

Chat uses HTTP polling. `ChatContext.jsx` polls `api/chat/fetch_new_messages.php` for new messages, edits, deletions, and typing state. Notifications are database rows read by the bell page. Browser push is optional and needs a separate worker (see [BROWSER_PUSH.md](https://github.com/SameerJain/Dorm-Mart/blob/dev/dorm-mart/docs/BROWSER_PUSH.md)).

For how each feature behaves, read [PROJECT_HANDOFF.md](https://github.com/SameerJain/Dorm-Mart/blob/dev/dorm-mart/docs/PROJECT_HANDOFF.md).
