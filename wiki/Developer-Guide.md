# Developer Guide

Dorm Mart is a React frontend (built with Vite) on top of a PHP API and a MySQL database. Production runs on Railway at [dormmart.me](https://dormmart.me).

If you're new, read these in order:

1. [Local Setup](Local-Setup): install the tools, create your env file, and start the app
2. [Architecture](Architecture): where the code lives and how a request flows
3. [Database](Database): how to change a table and how the test accounts work
4. [Testing](Testing): the checks to run before you push
5. [Deployment](Deployment): how a change reaches production

## Ground rules

- Run every `npm`, `php`, and `composer` command from the `dorm-mart` folder. The repository root has no `package.json` on purpose.
- Never hand-write an `ALTER TABLE` or a numbered migration. Edit the table's file in `schema/` and run the sync (see [Database](Database)).
- Never load test fixtures into a shared or production database. The fixture script refuses non-local hosts for this reason.
- Keep secrets in `.env.*` files, which git ignores. Anything named `REACT_APP_*` ends up in the public bundle.
- Follow the [naming conventions](https://github.com/SameerJain/Dorm-Mart/blob/dev/dorm-mart/docs/naming-conventions.md) for new files, folders, and endpoints.

## Deeper references in the repo

| Document | What it covers |
| --- | --- |
| [README.project_setup.md](https://github.com/SameerJain/Dorm-Mart/blob/dev/README.project_setup.md) | Every build method, including the older Aptitude and Cattle servers |
| [PROJECT_HANDOFF.md](https://github.com/SameerJain/Dorm-Mart/blob/dev/dorm-mart/docs/PROJECT_HANDOFF.md) | Feature-by-feature description of how the app behaves today |
| [environment_configuration.md](https://github.com/SameerJain/Dorm-Mart/blob/dev/dorm-mart/docs/environment_configuration.md) | Every environment variable and which env file is read when |
| [TESTING_AND_RELIABILITY.md](https://github.com/SameerJain/Dorm-Mart/blob/dev/dorm-mart/docs/TESTING_AND_RELIABILITY.md) | Test commands, test-writing rules, and mutation testing |
| [RESEND_SETUP.md](https://github.com/SameerJain/Dorm-Mart/blob/dev/dorm-mart/docs/RESEND_SETUP.md) | Sending email through Resend |
| [BROWSER_PUSH.md](https://github.com/SameerJain/Dorm-Mart/blob/dev/dorm-mart/docs/BROWSER_PUSH.md) | Browser push notifications |
| [stripe-activation-checklist.md](https://github.com/SameerJain/Dorm-Mart/blob/dev/dorm-mart/docs/stripe-activation-checklist.md) | Turning on real Stripe payments |
