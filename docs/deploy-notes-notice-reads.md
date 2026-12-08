# Notice read state (`notice_reads`) - release notes

The dashboard notice widget and the "See all" feed now grey out notices the user
has opened. Reads are stored in a new table, `notice_reads`, written by
`POST admin/notice/{id}/read`.

One migration, no new package, no config or `.env` change, no frontend build.

```
database/migrations/2026_12_07_100000_create_notice_reads_table.php
```

## Why the order matters

The new code reads `notice_reads` every time `/dashboard` or `/dashboard/feed`
renders for a user who has at least one notice. If the code is live and the table
is not, both pages return HTTP 500 for those users. The old code never reads the
table, so the table can exist safely before the new code goes live.

**Run the migration before the new code is activated. Never drop the table while
the new code is serving.**

## 1. Before the migration (DBA)

The table has foreign keys to `notices_notification.pk` and `user_credentials.pk`.
Both columns must be `bigint unsigned` in InnoDB tables, as on the dev database:

```sql
SHOW CREATE TABLE notices_notification;
SHOW CREATE TABLE user_credentials;
```

If either differs, stop and raise it: the migration fails. The table is built in
one `CREATE TABLE` statement, so a failure leaves nothing behind.

Also confirm the table does not already exist (`SHOW TABLES LIKE 'notice_reads';`
returns nothing).

### If release 5.4.1's migration already failed with error 1068

The 5.4.1 migration created the table and then failed adding the primary key
(`Multiple primary key defined`). This happens because Azure MySQL has
`sql_generate_invisible_primary_key` ON. It left a `notice_reads` table with a
hidden `my_row_id` key, no foreign keys, and no `migrations` row. Once the fixed
migration is on the server, in one go:

```sql
SELECT migration FROM migrations WHERE migration = '2026_12_07_100000_create_notice_reads_table';  -- must return nothing
DROP TABLE notice_reads;
```

then run the migration as in step 2 straight away. Between the `DROP` and the
migration the dashboard returns 500 for users with a notice, so keep that gap short.

## 2. Production execution: migration BEFORE code activation

1. Keep the new release inactive.
2. DBA runs the migration on its own:

   ```
   php artisan migrate --force --path=database/migrations/2026_12_07_100000_create_notice_reads_table.php
   ```

3. Confirm the table exists with both foreign keys:

   ```sql
   SHOW CREATE TABLE notice_reads;   -- PRIMARY KEY (user_id, notice_pk), 2 FOREIGN KEY constraints
   SELECT migration FROM migrations WHERE migration = '2026_12_07_100000_create_notice_reads_table';
   ```

4. Activate the new code.

## 3. Post-deploy checks

With one staff login and one officer-trainee login that each have a visible notice:

- `/dashboard` and `/dashboard/feed?tab=notices` return 200.
- Opening a notice (dashboard modal, or a click on the feed) adds one row to
  `notice_reads` for that login, and the card stays grey after a reload.
- Opening it again does not add a second row.

## 4. Rollback

1. Revert the code first. The old code ignores `notice_reads`. Do not drop the
   table while the new code is still serving.
2. Do not run `php artisan migrate:rollback` to remove it. After the revert the
   migration file is gone, so the command prints `Migration not found`, exits 0
   and changes nothing. Worse, while this migration's row is the latest batch,
   **every later `migrate:rollback` does the same and rolls back nothing**.
3. Once the old code is confirmed live, remove the table and its row together,
   in the same change window and before any other rollback is attempted:

   ```sql
   DROP TABLE notice_reads;
   DELETE FROM migrations WHERE migration = '2026_12_07_100000_create_notice_reads_table';
   ```

   Then confirm `SHOW TABLES LIKE 'notice_reads';` returns nothing and the
   `migrations` row is gone. Read data is lost; it only affects which notices
   show as read, and a re-deploy starts from no reads.
