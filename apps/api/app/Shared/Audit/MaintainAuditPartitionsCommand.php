<?php

declare(strict_types=1);

namespace App\Shared\Audit;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Scheduled monthly (routes/console.php). Runs with the default connection, whose user may alter
 * tables; the `audit` connection's user may only insert and select.
 */
final class MaintainAuditPartitionsCommand extends Command
{
    protected $signature = 'audit:partitions';

    protected $description = 'Add the monthly partitions of the audit log for the coming months (MySQL)';

    public function handle(): int
    {
        $added = AuditPartitions::ensure(DB::connection());

        $this->components->info($added === []
            ? 'The audit log already has its partitions.'
            : 'Added partitions: '.implode(', ', $added));

        return self::SUCCESS;
    }
}
