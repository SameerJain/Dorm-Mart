# Local Setup

There are two ways to run Dorm Mart on your machine. Option A is for day-to-day development, with hot reload. Option B runs the same container production uses, which helps when you're chasing a deploy problem.

## What to install

- [Git](https://git-scm.com/)
- [Node.js](https://nodejs.org/) 22 (the version production builds with), with npm
- PHP 8.3 and MySQL or MariaDB. On Windows, [XAMPP](https://www.apachefriends.org/) gives you both.
- [Composer](https://getcomposer.org/)
- For Option B only: [Docker Desktop](https://www.docker.com/products/docker-desktop/)

## Get the code

```powershell
git clone https://github.com/SameerJain/Dorm-Mart.git
cd Dorm-Mart/dorm-mart
npm install
composer install
```

## Option A: development servers

1. Start MySQL (in XAMPP, click **Start** next to MySQL) and create an empty database, for example `dorm_mart`.
2. Copy `.env.example` to `.env.development` and fill in `DB_HOST`, `DB_NAME`, `DB_USERNAME`, and `DB_PASSWORD`. The comments in the file explain the rest. Mail settings can stay blank unless you're testing email.
3. Create the tables, then load the test accounts:

   ```powershell
   php api/database/migrate_schema.php
   php api/database/migrate_data.php
   ```

4. Start the API and the frontend in two terminals:

   ```powershell
   npm run start:api
   ```

   ```powershell
   npm run start-local-win
   ```

   On macOS or Linux, use `npm run start-local-mac` instead.

5. Open <http://localhost:3000>. The Vite dev server forwards `/api`, `/images`, `/media`, and `/data` to the PHP server on port 8080.

On Windows, `build-scripts-win\dev.bat` (run from the repository root) does steps 3 and 4 for you every time it starts.

## Option B: the production container

```powershell
docker compose -f docker-compose.local.yml up --build
docker compose -f docker-compose.local.yml exec app php api/database/migrate_data.php
```

The app is at <http://localhost:8080>. It uses its own throwaway database. `docker compose -f docker-compose.local.yml down -v` stops it and deletes that data.

## Log in

Every test account loaded by `migrate_data.php` is listed in `dorm-mart/data/*.sql`. They all use the password `1234!`, except `testuser102@buffalo.edu`, which uses `testaccount`. For example, `chatuser1@buffalo.edu` and `chatuser2@buffalo.edu` already have chats with each other.

To make a moderator account:

```powershell
php api/database/create_moderator.php moderator@buffalo.edu "a-strong-password" "Dorm Mart" "Moderator"
```

## Check that it works

```powershell
npm run check
```

This runs the linters and both test suites. It needs no database or network. See [Testing](Testing) for the rest.

## Common problems

| Problem | Fix |
| --- | --- |
| Missing-module errors right after `npm install` | Stop the dev server before installing packages, then start it again. |
| Locked out after too many login attempts | `php api/utility/reset_session_lockout.php` |
| "Too many requests" on Forgot Password | `php api/utility/manage_forgot_password_rate_limiting.php` |
| The profanity filter only knows a few words | Run `composer install`, then `php api/database/migrate_schema.php --reseed-profanity`. |
| A page shows old code after a rebuild | Hard-reload the browser (Ctrl+Shift+R). |
