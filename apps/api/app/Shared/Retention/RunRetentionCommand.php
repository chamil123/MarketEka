<?php

declare(strict_types=1);

namespace App\Shared\Retention;

use App\Shared\Audit\Actor;
use App\Shared\Audit\AuditLog;
use Illuminate\Console\Command;
use Throwable;

/**
 * The nightly retention job (K-4-19; 12 §1.10, 11 §16 point 4): every module's rules, each on its
 * own, then one audit entry with how many records each rule removed or emptied and which failed.
 * A rule that fails is reported and the others still run; the job then exits with a failure, so
 * the scheduler's alerting sees it. A period in config/retention.php that no rule applies is a
 * failure too: it would be quoted in the privacy notice and never kept.
 */
final class RunRetentionCommand extends Command
{
    protected $signature = 'retention:run';

    protected $description = 'Apply the retention periods of config/retention.php and record a summary in the audit log';

    public function handle(AuditLog $audit): int
    {
        /** @var array<string, int> $done */
        $done = [];
        /** @var list<string> $failed */
        $failed = [];

        /** @var RetentionTask $task */
        foreach ($this->laravel->tagged(RetentionTask::TAG) as $task) {
            foreach ($task->rules() as $key => $rule) {
                try {
                    Retention::period($key);
                    $done[$key] = $rule();
                } catch (Throwable $e) {
                    report($e);
                    $failed[] = $key;
                }
            }
        }
        $unapplied = array_values(array_diff(Retention::keys(), array_keys($done), $failed));

        $audit->record('retention.run', after: ['done' => $done, 'failed' => $failed, 'unapplied' => $unapplied], actor: Actor::system());

        $this->table(['Rule', 'Records'], array_map(static fn (string $key, int $count): array => [$key, $count], array_keys($done), $done));
        foreach ($failed as $key) {
            $this->components->error("Failed: {$key}");
        }
        foreach ($unapplied as $key) {
            $this->components->error("No rule applies the period [{$key}]");
        }

        return $failed === [] && $unapplied === [] ? self::SUCCESS : self::FAILURE;
    }
}
