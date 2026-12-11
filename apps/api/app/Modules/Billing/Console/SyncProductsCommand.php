<?php

declare(strict_types=1);

namespace App\Modules\Billing\Console;

use App\Modules\Billing\Actions\SyncProducts;
use Illuminate\Console\Command;

/** Writes config/billing.php's products and plans to the database (K-6-01). Run after a deploy. */
final class SyncProductsCommand extends Command
{
    protected $signature = 'billing:products';

    protected $description = 'Write the products and plans of config/billing.php to the database';

    public function handle(SyncProducts $sync): int
    {
        $created = $sync->run();
        $this->info("{$created['products']} products and {$created['plans']} plans created; the rest are up to date.");

        return self::SUCCESS;
    }
}
