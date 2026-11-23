# Testing

Run these from `dorm-mart` before you push.

## Every change

```powershell
npm run check
```

This one command runs the PHP linter, ESLint (including its accessibility rules), the repo's own guard scripts (form labels, endpoint guards, secrets, line endings, useless tests), the Jest frontend tests, and the PHP backend tests. It needs no database or network connection.

## Changes that touch the database or an endpoint

```powershell
npm run test:backend:integration
```

These tests run against your local database and change its data, so they refuse to run against any host that isn't local. Run `php api/database/migrate_schema.php` first so your tables are current.

## Other checks

| Command | When to run it |
| --- | --- |
| `npm run lint:phpstan` | After changing PHP. It's static analysis that catches type errors. |
| `npm run audit` | After adding or upgrading a dependency. It needs the network. |
| `npm run test:mutation` | When you want to know whether your tests actually catch bugs. It's slow. |

## Writing tests

- Frontend tests go in `src/__tests__/`, mirroring the path of the file under test.
- Backend tests go in `api/tests/` as plain PHP scripts and are added to the `test:backend` or `test:backend:integration` script in `package.json`.
- See a new test fail before you make it pass, so you know it tests something. [TESTING_AND_RELIABILITY.md](https://github.com/SameerJain/Dorm-Mart/blob/dev/dorm-mart/docs/TESTING_AND_RELIABILITY.md) explains this rule and the other test-writing rules.

## Manual acceptance tests

The steps for each Scrum board card are in the card's GitHub issue under **Tests**. Run them against the local container ([Local Setup](Local-Setup), Option B) with the seed accounts.
