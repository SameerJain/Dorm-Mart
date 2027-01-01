# Quick Start

**Note:** This project requires environment configuration.

1. Clone the repository and navigate to the `dorm-mart` directory
2. Run `npm install` to install dependencies
3. Set up your local database (see `README.project_setup.md` for schema migration details)
4. Start the development server: `npm run start-local-win` (or `-mac`) and run `npm run start:api` in the `dorm-mart` directory

The frontend is built with Vite: `npm run start-local-win` starts the dev server with hot reload, `npm run build` writes the production bundle to `dorm-mart/build`, `npm test` runs the Jest tests once, and `npm run lint` runs ESLint.

Stop the React development server before running `npm install`, `npm ci`, or dependency-update commands. Replacing files in `node_modules` while the compiler is running can cause temporary missing-module errors.

# Build Method 1: Run React and PHP Server

1. `npm run start-local-win` (or `npm run start-local-mac` on macOS/Linux)
2. `npm run start:api`
   1. (`C:\xampp\php\php.exe -S localhost:8080 router.php`)
   2. (You Must be inside the dorm-mart folder for this to work)
   3. (It is recommended you also install PHP locally on your machine in addition to XAMMP)
3. The React dev server (Vite) runs on http://localhost:3000. It forwards `/api`, `/images`, `/media` and `/data` to the PHP server on port 8080; see `server.proxy` in `dorm-mart/vite.config.mjs`

# Build Method 2 : Run Apache Server locally

1. Create /serve/dorm-mart folder in htdocs directory
2. Navigate to your project located in htdocs (if you don't have your project in this directory, copy/paste them)
3. `npm install` to download any new libraries
4. `npm run build-local` to create build folder for local server (add -win or -mac at the end depending on your machine)
5. Upload the build/\*, schema, api, and .env.local, and any necessary files and folders to /serve/dorm-mart
   1. (\*Copy and paste out all of the contents of the build folder, they cant still be inside the build folder)
   2. (You could make a script to automate this)
   3. (These list of files and folders are subject to change as the project grows)
6. Navigate to localhost/serve/dorm-mart from your browser since that is the file path
7. You now should have the app running on your local apache server
8. Make sure to sync the db schema to your local mysql: `php api/database/migrate_schema.php` (one SQL file per table in `schema/`; edit a file and rerun to change the table, no numbered migrations)
9. To load (or reset) the test fixtures in your local db, run `php api/database/migrate_data.php`. It resets only the fixture accounts' data; any other account or data in your local db is left alone. It refuses to run against a non-local database.

### Moderator account

After applying schema migrations, create or promote a moderator without committing privileged credentials:

```powershell
php api/database/create_moderator.php moderator@buffalo.edu "use-a-strong-password" "Dorm Mart" "Moderator"
```

Moderator accounts use the normal login page and are sent to `/app/moderation` after login.

### Profanity word list

`migrate_schema.php` seeds most of the profanity filter's word list from the `snipe/banbuilder` Composer package (kept out of git — see "Profanity word list" in `dorm-mart/docs/PROJECT_HANDOFF.md`). If your local `dorm-mart/vendor/` came from `git pull` rather than a fresh `composer install`, run `composer install` from `dorm-mart/` once so that seeding step has the word-list files to read. If you skip it, the sync still succeeds; you'll just start with the smaller base list at the bottom of `schema/profanity_words.sql` until you run `composer install` and `php api/database/migrate_schema.php --reseed-profanity`.

# How does the server serve the app?

1. `"homepage"` in `dorm-mart/package.json` tells the build (`dorm-mart/vite.config.mjs`) what base URL the app is hosted under. The current value is `"."`, which makes the paths relative so the same build works under any folder; setting `PUBLIC_URL` overrides it. It only affects asset paths (CSS, JS, and images), not routing.

2. Apache just serves whatever's in that folder: index.html, JS, CSS, etc.
   - Go to `https://dormmart.me/#/login` and Apache hands back the same index.html every time, because that's the only file that's actually there.

3. React Router takes it from there once the browser has loaded that index.html.
   - Everything after the `#` never reaches the server at all. React Router reads the hash (`#/login`) on the client and renders the matching page.

# Railway and uploaded images

- On **Railway** (and similar), the app shell is often a React `build/` plus PHP. Browsers must load user uploads via **`/api/media/image.php?url=...`**, not as raw `/images/...` paths on the static host (those requests do not hit the PHP `images/` folder and tend to 404, which shows the gray “No photo” placeholder).
- The **container filesystem is ephemeral** unless you attach a **volume**: new deploys or restarts can delete uploaded files. Set **`DATA_UPLOADS_DIR`** to the persistent upload root; the app stores product/profile files under `DATA_UPLOADS_DIR/images` and chat/review files under `DATA_UPLOADS_DIR/media`.
- To test any local branch/commit on Railway without merging it into `dev`, install and link Railway CLI 4.30.5 or newer once, then run `build-scripts-win\railway.bat` from the repo root. The script deploys the local `dorm-mart/` directory with `railway up`, waits for the result, and accepts `-Note "your message"`. Use `-Detach` only when you intentionally want to queue the deployment without waiting for its result.

# Development Utilities

- Clear forgot password rate limit: `php api/utility/manage_forgot_password_rate_limiting.php` (run from dorm-mart folder)
- Clear login lockout timer: `php api/utility/reset_session_lockout.php` (run from dorm-mart folder)
- Browser push worker: `php api/utility/send_browser_push.php --watch` (needs VAPID keys; see `dorm-mart/docs/BROWSER_PUSH.md`)
- More docs are in `dorm-mart/docs`

# Windows Powershell Build Scripts Commands

Run the supported development launcher from the repository root:
`C:\xampp\htdocs\f25-no-brainers\build-scripts-win\dev.bat`

The repository root intentionally has no `package.json`, so do not run `npm start` there. Manual npm and PHP commands must be run from the `dorm-mart` directory. The launcher resolves its own repository path and will leave services alone when their expected ports are already in use. Each start also runs `php api/database/migrate_schema.php` and `php api/database/migrate_data.php`, so the tables match `schema/` and the seed accounts' data is reset (other local accounts are left alone).

**Build Method 1: Local Development:**
`C:\xampp\htdocs\f25-no-brainers\build-scripts-win\dev.bat`

**Build Method 2: Apache Server:**
`C:\xampp\htdocs\f25-no-brainers\build-scripts-win\apache.bat`
