<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Console;

use App\Modules\Catalogue\Actions\CatalogueCache;
use App\Modules\Catalogue\Actions\Import\ImportPhotoHints;
use Illuminate\Console\Command;

/**
 * Loads only the photo prompts and the values implied by an option (D29) from data/catalogue/out.
 * Safe after staff have edited the catalogue, unlike `catalogue:import`: the back office does not
 * edit these two columns, so a release that changes src/fields.py's prompts or src/defaults.py
 * runs this, and every other edit staff made stays.
 */
final class ImportPhotoHintsCommand extends Command
{
    protected $signature = 'catalogue:vision
        {--data= : The repository data/ folder (default: config catalogue.seed_path)}';

    protected $description = 'Load the photo prompts and implied values from data/catalogue (idempotent; changes nothing else in the catalogue)';

    public function handle(ImportPhotoHints $hints): int
    {
        $data = rtrim((string) ($this->option('data') ?: config('catalogue.seed_path')), '/\\');
        $results = $hints("{$data}/catalogue/out");
        CatalogueCache::bump();

        $this->table(
            ['Table', 'Created', 'Updated', 'Unchanged', 'Retired'],
            array_map(static fn ($r) => array_values($r->toArray()), array_values($results)),
        );

        return self::SUCCESS;
    }
}
