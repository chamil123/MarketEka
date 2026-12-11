<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Artisan;

/**
 * Reference data every environment needs: categories, fields, options, units, safety notices
 * and places, from the repository's data/ folder.
 */
final class CatalogueSeeder extends Seeder
{
    public function run(): void
    {
        Artisan::call('catalogue:import');
    }
}
