<?php

declare(strict_types=1);

namespace App\Modules\Search\Actions;

use App\Modules\Listings\Contracts\SearchableAds;
use App\Modules\Search\Contracts\SearchUnavailable;
use App\Modules\Search\Engine\SearchEngine;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Builds the index again from MySQL (K-3-01, 10 §3.4 condition 3), without a moment when search
 * is empty or half-built:
 *
 *   1. leftovers of a rebuild that stopped half-way are deleted;
 *   2. a new index `<live>__<time>` gets the settings, then every ad search may show;
 *   3. if it holds as many ads as were sent, it is swapped with the live one in one step, and the
 *      old contents are deleted; if not, the new index is deleted and the live one is untouched;
 *   4. the changes that waited meanwhile are applied (Indexer::sync waits during a rebuild).
 *
 * One rebuild at a time (a lock of two hours).
 */
final class RebuildIndex
{
    public function __construct(
        private readonly SearchEngine $engine,
        private readonly SearchableAds $ads,
        private readonly AdDocuments $documents,
        private readonly IndexLayout $layout,
        private readonly Indexer $indexer,
    ) {}

    /**
     * @param  (callable(int): void)|null  $progress  told how many ads are in, after each chunk
     * @return array{index: string, ads: int, seconds: float}
     *
     * @throws RuntimeException search is off, or a rebuild is running
     * @throws SearchUnavailable the engine failed; the live index is as it was
     */
    public function run(?callable $progress = null): array
    {
        if (! Indexer::enabled()) {
            throw new RuntimeException('Search is off (SEARCH_ENGINE=null): there is no index to rebuild.');
        }
        $lock = Cache::lock('search:rebuild', 7200);
        if (! $lock->get()) {
            throw new RuntimeException('A rebuild is already running.');
        }

        $started = microtime(true);
        $live = $this->layout->live();
        Cache::put(Indexer::REBUILDING, true, 7200);
        try {
            foreach ($this->engine->indexes($live.IndexLayout::BUILDING) as $leftover) {
                $this->engine->drop($leftover);
            }

            $next = $live.IndexLayout::BUILDING.now()->format('YmdHis');
            $this->engine->create($next);
            $this->engine->configure($next, $this->layout->settings());
            $sent = $this->ads->each($this->layout->marketId(), (int) config('search.rebuild_chunk'), function (array $ads) use ($next, $progress): void {
                $this->engine->upsert($next, array_map($this->documents->of(...), $ads));
                if ($progress !== null) {
                    $progress(count($ads));
                }
            });

            $held = $this->engine->count($next);
            if ($held !== $sent) {
                $this->engine->drop($next);
                throw new SearchUnavailable("The new index holds {$held} of the {$sent} ads sent; the live index is unchanged.");
            }

            if (! $this->engine->exists($live)) {
                $this->engine->create($live);
            }
            $this->engine->swap($live, $next);
            $this->engine->drop($next);
        } finally {
            Cache::forget(Indexer::REBUILDING);
            $lock->release();
        }

        $this->indexer->sync();
        $seconds = round(microtime(true) - $started, 1);
        Log::info('Search index rebuilt', ['index' => $live, 'ads' => $sent, 'seconds' => $seconds]);

        return ['index' => $live, 'ads' => $sent, 'seconds' => $seconds];
    }
}
