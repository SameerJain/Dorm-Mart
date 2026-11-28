# Deployment

Production is [dormmart.me](https://dormmart.me), hosted on Railway.

## How a change ships

1. Work on a feature branch and open a pull request into **`dev`**.
2. When the pull request merges, Railway builds the `dev` branch. Pushing to any other branch, including `main`, deploys nothing.
3. Railway builds [`dorm-mart/Dockerfile`](https://github.com/SameerJain/Dorm-Mart/blob/dev/dorm-mart/Dockerfile): Node builds the frontend, Composer installs the PHP packages, and the result runs on PHP 8.3 with Apache.
4. Before switching traffic, Railway runs `php api/database/migrate_schema.php` against the production database. This is the `preDeployCommand` in [`railway.toml`](https://github.com/SameerJain/Dorm-Mart/blob/dev/dorm-mart/railway.toml).
5. Traffic moves to the new version only once `/` responds, within 120 seconds. A failed deploy leaves the previous version running.

## Testing a branch on Railway without merging

With the Railway CLI (version 4.30.5 or newer) installed and linked, run this from the repository root:

```powershell
build-scripts-win\railway.bat -Note "what you're testing"
```

It uploads your local `dorm-mart/` folder with `railway up` and waits for the result. There's only a production environment, so this deploys to the live site. Check with the team first.

To reproduce a deploy problem without touching production, run the same container locally ([Local Setup](Local-Setup), Option B).

## Production settings to keep

Railway's service variables hold the production configuration. These are easy to break:

- `TRUSTED_PROXY_IPS` must be `100.64.0.0/10,::ffff:100.64.0.0/106`. Without it, every API call redirects to itself and login shows "Failed to fetch", while the home page still loads.
- `DATA_UPLOADS_DIR` must point at the mounted volume, or uploaded images disappear on the next deploy.
- Email needs `RESEND_API_KEY` (see [RESEND_SETUP.md](https://github.com/SameerJain/Dorm-Mart/blob/dev/dorm-mart/docs/RESEND_SETUP.md)).

Every variable is described in [environment_configuration.md](https://github.com/SameerJain/Dorm-Mart/blob/dev/dorm-mart/docs/environment_configuration.md).

## When a deploy fails

1. `railway status --json` shows the latest deployment's ID and status.
2. `railway logs --deployment <id>` shows the deploy log. A build that succeeds but then times out on the health check only shows its error in the deploy log, not the build log.
3. A schema sync failure stops the deploy before traffic moves. Fix the schema file and merge again.

## Background services

- Promotional digest emails run as a Railway cron service ([`railway.promotional.toml`](https://github.com/SameerJain/Dorm-Mart/blob/dev/dorm-mart/railway.promotional.toml)).
- Browser push needs a worker service and VAPID keys ([BROWSER_PUSH.md](https://github.com/SameerJain/Dorm-Mart/blob/dev/dorm-mart/docs/BROWSER_PUSH.md)).
