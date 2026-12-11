<?php

declare(strict_types=1);

namespace App\Shared\Monitoring;

use App\Shared\Backup\Backups;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * `monitor:check`, every 15 minutes (K-1-05): what can go wrong quietly, raised as alerts.
 *
 *   - the newest backup is older than `backup_max_age_hours`, or there is none, or the backup disk
 *     cannot be read: a failed night is caught even if its own alert was lost;
 *   - `failed_jobs_per_hour` or more background jobs failed in the last hour.
 *
 * The search index's lag has its own alert (search:sync). Exits 1 when it raised anything.
 */
final class MonitorCheckCommand extends Command
{
    protected $signature = 'monitor:check';

    protected $description = 'Check backups and failing jobs, and alert the people on call';

    public function handle(Backups $backups, Alerts $alerts): int
    {
        $problems = [...$this->backup($backups), ...$this->jobs()];
        foreach ($problems as $key => $summary) {
            $alerts->raise($key, $summary);
            $this->components->error($summary);
        }
        if ($problems === []) {
            $this->components->info('Backups and jobs are fine.');
        }

        return $problems === [] ? self::SUCCESS : self::FAILURE;
    }

    /** @return array<string, string> */
    private function backup(Backups $backups): array
    {
        $hours = (int) config('monitoring.checks.backup_max_age_hours', 26);
        try {
            $newest = $backups->list()[0]['created_at'] ?? null;
        } catch (Throwable $e) {
            return ['backup_unreadable' => 'The backup disk cannot be read: '.$e->getMessage()];
        }
        if (! is_string($newest)) {
            return ['backup_missing' => 'There is no backup at all.'];
        }
        $age = CarbonImmutable::parse($newest)->diffInMinutes(CarbonImmutable::now()) / 60;

        return $age > $hours ? ['backup_stale' => sprintf('The newest backup is %.1f hours old (more than %d).', $age, $hours)] : [];
    }

    /** @return array<string, string> */
    private function jobs(): array
    {
        $threshold = (int) config('monitoring.checks.failed_jobs_per_hour', 10);
        $table = (string) config('queue.failed.table', 'failed_jobs');
        if ($threshold < 1 || ! Schema::hasTable($table)) {
            return [];
        }
        $failed = DB::table($table)->where('failed_at', '>=', now()->subHour())->count();

        return $failed >= $threshold ? ['jobs_failing' => "{$failed} background jobs failed in the last hour."] : [];
    }
}
