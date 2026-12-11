<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Billing\Database\Seeders\BillingSeeder;
use App\Modules\Catalogue\Database\Seeders\CatalogueSeeder;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // Reference data every environment needs. Members sign up by phone; staff with staff:create.
        $this->call(CatalogueSeeder::class);
        // What Marketeka sells (K-6-01), for the default market; no prices until staff publish them.
        $this->call(BillingSeeder::class);
    }
}
