<?php

declare(strict_types=1);

namespace App\Shared\Backup;

use Illuminate\Console\Command;
use Throwable;

/**
 * `backup:drill`: the restore drill (K-L-03; 10: every quarter, into a clean environment, timed).
 * Restores the newest backup, or the one named, into the drill database and checks it. Fails, with
 * the reasons, when anything is wrong or the restore is too slow. docs/runbooks/restore-drill.md
 * says how to run it and what to write down.
 */
final class DrillBackupCommand extends Command
{
    protected $signature = 'backup:drill
        {name? : A backup by its name (marketeka-YYYYMMDD-HHMMSS); the newest when left out}
        {--keep : Leave the restored database in place, to look at it}';

    protected $description = 'Restore a backup into the drill database, check it against its manifest, and time it';

    public function handle(Backups $backups): int
    {
        $name = $this->argument('name');
        try {
            $report = $backups->drill(is_string($name) ? $name : null, (bool) $this->option('keep'));
        } catch (Throwable $e) {
            $this->components->error('The drill could not start: '.$e->getMessage());

            return self::FAILURE;
        }

        $this->table(['Step', 'Seconds'], array_map(static fn (string $step, float $s): array => [$step, $s], array_keys($report['seconds']), $report['seconds']));
        $this->line(sprintf('%s: %d tables, %s rows restored.', $report['name'], $report['tables'], number_format($report['rows'])));
        foreach ($report['warnings'] as $warning) {
            $this->components->warn($warning);
        }
        foreach ($report['problems'] as $problem) {
            $this->components->error($problem);
        }
        if ($report['ok']) {
            $this->components->info('Drill passed.');
        }

        return $report['ok'] ? self::SUCCESS : self::FAILURE;
    }
}
