<?php

declare(strict_types=1);

namespace App\Shared\Backup;

use App\Shared\Monitoring\Alerts;
use Illuminate\Console\Command;
use Throwable;

/** `backup:run`: one backup of the database now (K-1-06). Scheduled nightly. */
final class RunBackupCommand extends Command
{
    protected $signature = 'backup:run';

    protected $description = 'Back the database up now, encrypted, to the backup disk, and drop the backups no longer kept';

    public function handle(Backups $backups, Alerts $alerts): int
    {
        try {
            $made = $backups->run();
        } catch (Throwable $e) {
            $this->components->error('No backup was made: '.$e->getMessage());
            $alerts->raise('backup_failed', 'The nightly backup failed: '.$e->getMessage());

            return self::FAILURE;
        }
        $this->components->info(sprintf('Backup %s: %s KB, %d tables, in %s s; %d old ones dropped.', $made['name'], number_format($made['bytes'] / 1024, 1), $made['tables'], $made['seconds'], $made['pruned']));

        return self::SUCCESS;
    }
}
