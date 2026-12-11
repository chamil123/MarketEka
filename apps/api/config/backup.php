<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Backups (K-1-06, K-L-03; 10 "restore drill every quarter, into a clean environment, timed")
|--------------------------------------------------------------------------
|
| The database provider's point-in-time recovery is the first line (its terms confirmed in writing,
| by the owner). This is the second, independent of it: a nightly dump of the whole database,
| compressed and encrypted on the server before it leaves, kept on its own disk.
|
|   php artisan backup:key     prints a new key for BACKUP_KEY (keep a copy outside the servers)
|   php artisan backup:run     one backup now (scheduled nightly)
|   php artisan backup:drill   restores the newest backup into the drill database, checks it, times it
|
| A backup holds members' personal data: it is never written unencrypted, and without BACKUP_KEY
| no backup is made at all.
*/

return [
    // Its own disk: in production a private bucket of its own, never the media one, ideally with
    // another provider or region than the database (BACKUP_DISK).
    'disk' => env('BACKUP_DISK', 'local'),
    'path' => 'backups',

    // Where a backup's dump is written while it is made, before it is encrypted: a folder of the
    // application's own, readable by its user only (0700, files 0600), never the shared system temp
    // folder, where other users of the server could read members' data (security review, 9 Dec 2026).
    'work_dir' => env('BACKUP_WORK_DIR') ?: storage_path('app/private/backup-work'),

    // The database backed up: the site's (null), unless another connection is named.
    'connection' => env('BACKUP_CONNECTION'),

    // 32 random bytes, base64 (backup:key). Losing it loses every backup made with it.
    'key' => env('BACKUP_KEY'),

    // How many to keep: the nightly ones, and the first of each month beyond them [A].
    'keep' => ['nightly' => 14, 'monthly' => 12],

    // The MySQL client tools on the server (the dump and the drill's load).
    'mysqldump' => env('BACKUP_MYSQLDUMP', 'mysqldump'),
    'mysql' => env('BACKUP_MYSQL', 'mysql'),

    'drill' => [
        // Where a drill restores: a database connection of its own (config/database.php
        // `backup_drill`), never the one the site runs on. Its database is emptied first.
        'connection' => env('BACKUP_DRILL_CONNECTION', 'backup_drill'),
        // A restore slower than this fails the drill: the time to be back after losing the database [A].
        'target_minutes' => 60,
    ],
];
