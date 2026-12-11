<?php

declare(strict_types=1);

namespace App\Modules\Search\Jobs;

use App\Modules\Search\Actions\Indexer;
use App\Modules\Search\Contracts\SearchUnavailable;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/**
 * Applies the waiting changes to the index soon after an ad changes (K-3-02). One waits in the
 * queue at a time; a change made while one runs queues the next. If the engine cannot be
 * reached, the changes stay queued: `search:sync` tries again every minute and raises the alert.
 */
final class SyncSearchIndex implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $uniqueFor = 300;

    public function handle(Indexer $indexer): void
    {
        try {
            $indexer->sync();
        } catch (SearchUnavailable $e) {
            Log::warning('Search index not updated; the changes wait for the next sync', ['error' => $e->getMessage()]);
        }
    }
}
