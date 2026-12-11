# Backups and the restore drill

For whoever runs Marketeka's servers. It covers the nightly backup, setting backups up the first time, the quarterly restore drill (backlog K-L-03; `10-technical-architecture.md`: "every quarter, into a clean environment, timed") and what to do when the database is lost.

## What is backed up, and where

There are two kinds of backup.

1. **The database provider's point-in-time recovery.** This is the first line. Its terms (how far back, how fast) must be confirmed in writing by the provider; the owner keeps that letter (K-1-06).
2. **Our own nightly backup.** This one does not depend on the provider. Every night at 02:00 Sri Lanka time, `php artisan backup:run` does the following:
   - dumps the whole database (MySQL: `mysqldump` in one transaction);
   - compresses it and encrypts it on the server with `BACKUP_KEY`;
   - writes it to the backup disk (`BACKUP_DISK`) with a manifest: when it was made, a checksum, and every table with its number of rows.

   The last 14 nightly backups are kept, plus the oldest of each month for a year. Each backup is in the audit log (`backup.made`). A failed backup ends with an error, so the scheduler's alert fires. The health dashboard shows "Hours since the last backup" (target: at most 26).

Photos are not in the database backup. They are in the media bucket, whose versioning or replication is set up with the hosting (K-1-03).

## Setting it up, once

1. Run `php artisan backup:key`. Put the key in the servers' secrets as `BACKUP_KEY`, and keep a second copy **outside** the servers, such as in the owner's password manager. Without the key, no backup can be opened, by anyone.
2. Create a private bucket for backups, separate from the media bucket, ideally with another provider or in another region than the database. Add it as a disk in `config/filesystems.php` and set `BACKUP_DISK` to it.
3. Create the drill database: an empty MySQL database, such as `marketeka_restore`, which the site never uses. Give its credentials as `BACKUP_DRILL_*` (see `.env.example`). Its user needs to create and drop tables in it, and nothing else.
4. Make sure `mysqldump` and `mysql` are installed on the server that runs the scheduler.
5. Run `php artisan backup:run` once by hand, then `php artisan backup:drill` (below).

## The drill, every quarter

Before you start, choose a quiet hour: the drill reads the backup disk and loads a whole database.

1. On the server, run:

   ```
   php artisan backup:drill
   ```

   It takes the newest backup. To drill an older one, give its name: `php artisan backup:drill marketeka-20261201-203000`.

   The drill does the following:
   - downloads the backup and checks its checksum;
   - decrypts it, and empties and loads the drill database;
   - checks that every table is there with its rows, and that the database is at the same migration;
   - times each step, and fails if the whole takes longer than 60 minutes (`backup.drill.target_minutes`).
2. Read the output:
   - **"Drill passed"** with the time of each step;
   - **warnings** list tables whose row counts changed between the count and the dump, which can happen on a busy table;
   - **errors** say what failed.
3. Write down in the operations log: the date, the backup's name, the total time, and pass or fail. The audit log keeps the same (`backup.drilled`), and the health dashboard shows "Days since a restore drill passed" (target: at most 92).
4. If you want to look inside the restored database, add `--keep`; it stays until the next drill. Otherwise the drill empties it at the end.

**If the drill fails:**

| The output says | What it means | What to do |
|---|---|---|
| "does not match its checksum" | The file changed on the backup disk | Drill the previous backup. Ask the storage provider about the bucket's integrity. |
| "was changed, or was made with another key" | Wrong `BACKUP_KEY`, or a damaged file | Check the key against the copy outside the servers, then drill again. |
| "Table … is missing" or "not at the same migration" | The dump or the load is incomplete | Check that `mysqldump` and `mysql` are the server's MySQL version. Rerun `backup:run`, then drill. |
| "took … minutes, over the target" | Restoring is too slow for the time we promise to be back | Tell the owner. Faster disks, or another place for the backups, are the usual answers. |
| "never restores over it" | The drill database is the site's | Fix `BACKUP_DRILL_*`: the drill must never point at the live database. |

Any failure is told to the owner the same day.

## When the database is lost

1. **First choice:** the provider's point-in-time recovery, to just before the loss. It loses the least.
2. **If that is not possible:** our newest backup.
   1. Restore it into a new, empty database: run `backup:drill --keep` with `BACKUP_DRILL_*` pointing at the new database.
   2. Check the drill's result.
   3. Point the site at the new database (`DB_*`) and restart it.
   4. Everything written since the backup is lost, at most a day. Tell the owner, who decides what to tell members.
3. Rebuild the search index afterwards: `php artisan search:rebuild`.

Never run a restore against the live database.

## Not covered yet

- Monitoring that alerts when the nightly backup fails, which comes with K-1-05.
- Media backups, which come with the hosting (K-1-03).
- A drill on the staging environment as part of each release.
