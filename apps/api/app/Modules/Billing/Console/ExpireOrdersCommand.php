<?php

declare(strict_types=1);

namespace App\Modules\Billing\Console;

use App\Modules\Billing\Actions\ExpireOrders;
use Illuminate\Console\Command;

/** Cancels orders left unpaid for `billing.pending_minutes` (K-6-03). Every five minutes. */
final class ExpireOrdersCommand extends Command
{
    protected $signature = 'billing:expire-orders';

    protected $description = 'Cancel orders left unpaid';

    public function handle(ExpireOrders $expire): int
    {
        $count = $expire->run();
        $this->info("{$count} unpaid orders cancelled.");

        return self::SUCCESS;
    }
}
