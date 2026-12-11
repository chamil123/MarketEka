<?php

declare(strict_types=1);

namespace App\Modules\Search\Console;

use App\Modules\Search\Actions\RebuildIndex;
use App\Modules\Search\Contracts\SearchIndex;
use Illuminate\Console\Command;
use RuntimeException;

/**
 * Builds the search index again from MySQL and swaps it in (K-3-01). Run it after a deploy that
 * changes the index's settings or documents, after a catalogue import, or if the index is lost.
 */
final class RebuildSearchIndexCommand extends Command
{
    protected $signature = 'search:rebuild';

    protected $description = 'Rebuild the search index from the database, then swap it in (K-3-01)';

    public function handle(RebuildIndex $rebuild, SearchIndex $index): int
    {
        $bar = $this->output->createProgressBar($index->status()->liveAds);
        try {
            $done = $rebuild->run(static fn (int $ads) => $bar->advance($ads));
        } catch (RuntimeException $e) {
            $this->newLine();
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }
        $bar->finish();
        $this->newLine(2);
        $this->components->info("Index {$done['index']} rebuilt: {$done['ads']} ads in {$done['seconds']} s.");

        return self::SUCCESS;
    }
}
