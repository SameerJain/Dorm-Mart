# Database

## The schema is declarative

Each table has one file in [`dorm-mart/schema/`](https://github.com/SameerJain/Dorm-Mart/tree/dev/dorm-mart/schema), named after the table, holding its `CREATE TABLE` statement. That file is the only description of the table.

To change a table:

1. Edit its file in `schema/`, or add a new file for a new table.
2. Run the sync:

   ```powershell
   php api/database/migrate_schema.php
   ```

The sync compares the files with the live database and applies only the difference: new tables, columns, indexes, and foreign keys, plus changed column definitions. It's safe to run again and again, and it never deletes rows. There are no numbered migrations and no list of applied ones.

Production runs the same command before every deploy (see [Deployment](Deployment)), so whatever you merge into `dev` reaches the production database automatically.

Production runs MySQL 9 while many local setups run MariaDB. Something that works on MariaDB can still fail on MySQL, for example a generated column over a foreign-key column. If your change does anything unusual, test it against a `mysql:9` container before merging.

## Test data

Test fixtures live in [`dorm-mart/data/`](https://github.com/SameerJain/Dorm-Mart/tree/dev/dorm-mart/data) and are loaded with:

```powershell
php api/database/migrate_data.php
```

It deletes only the data owned by the seed accounts (the emails in `data/*.sql`) and loads the files again. Other accounts in your local database are left alone. It refuses to run against anything but a local database, because the seed accounts have known passwords.

Seed accounts are protected from account deletion, so a test can't remove them by accident.

## The profanity word list

The profanity filter's word list is the one set of rows production needs from the start, so the schema sync seeds it, not `data/`. Most words come from the `snipe/banbuilder` Composer package. Run `composer install` before the sync, or the filter starts with only the short list at the bottom of `schema/profanity_words.sql`. After installing, `php api/database/migrate_schema.php --reseed-profanity` loads the full list.
