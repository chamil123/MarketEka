<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Console;

use App\Modules\Catalogue\Actions\CatalogueCache;
use App\Modules\Catalogue\Actions\Import\ImportCategoryIcons;
use Illuminate\Console\Command;

/**
 * Loads only the category icon set (data/catalogue/out/icons.json). Safe after staff have edited
 * the catalogue, unlike `catalogue:import`: staff choose icons for categories but never edit the
 * drawings, so a release with new or redrawn icons runs this, and their choices stay.
 */
final class ImportCategoryIconsCommand extends Command
{
    protected $signature = 'catalogue:icons
        {--data= : The repository data/ folder (default: config catalogue.seed_path)}';

    protected $description = 'Load the category icon set from data/catalogue (idempotent; keeps the icons staff chose for categories)';

    public function handle(ImportCategoryIcons $icons): int
    {
        $data = rtrim((string) ($this->option('data') ?: config('catalogue.seed_path')), '/\\');
        $result = $icons("{$data}/catalogue/out/icons.json");
        CatalogueCache::bump();

        $this->table(['Table', 'Created', 'Updated', 'Unchanged', 'Retired'], [array_values($result->toArray())]);

        return self::SUCCESS;
    }
}
