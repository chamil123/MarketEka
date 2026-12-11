<?php

declare(strict_types=1);

namespace App\Modules\Billing\Console;

use App\Modules\Billing\Actions\Reconcile;
use Illuminate\Console\Command;

/** Checks our payments against the gateway's records (K-6-04). Daily, early in the morning. */
final class ReconcileCommand extends Command
{
    protected $signature = 'billing:reconcile';

    protected $description = 'Check payments against the payment gateway';

    public function handle(Reconcile $reconcile): int
    {
        $run = $reconcile->run();
        if ($run === null) {
            $this->info('No payment gateway is set up: nothing to check.');

            return self::SUCCESS;
        }
        $this->info("{$run->orders_checked} orders checked, {$run->recovered} payments recovered, ".count($run->problems).' differences.');

        return $run->status === 'done' ? self::SUCCESS : self::FAILURE;
    }
}
