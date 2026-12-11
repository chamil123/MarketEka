<?php

declare(strict_types=1);

namespace App\Modules\Billing\Database\Seeders;

use App\Modules\Billing\Actions\SyncProducts;
use Illuminate\Database\Seeder;

/** The products and plans of config/billing.php (K-6-01), after the catalogue's markets. No prices: staff publish them (BR9). */
final class BillingSeeder extends Seeder
{
    public function run(SyncProducts $sync): void
    {
        $sync->run();
    }
}
