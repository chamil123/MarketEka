<?php

declare(strict_types=1);

namespace App\Modules\Search\Actions;

use App\Modules\Listings\Contracts\SearchableAds;
use App\Modules\Search\Contracts\IndexStatus;
use App\Modules\Search\Contracts\SearchIndex;
use App\Modules\Search\Contracts\SearchUnavailable;
use App\Modules\Search\Engine\SearchEngine;
use App\Modules\Search\Models\QueuedChange;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

/** The index's state and lag (K-3-02): the lag is the age of the oldest change still waiting. */
final class IndexHealth implements SearchIndex
{
    public function __construct(
        private readonly SearchEngine $engine,
        private readonly SearchableAds $ads,
        private readonly IndexLayout $layout,
    ) {}

    public function status(): IndexStatus
    {
        $index = $this->layout->live();
        $available = Indexer::enabled() && $this->engine->available();
        try {
            $documents = $available && $this->engine->exists($index) ? $this->engine->count($index) : null;
        } catch (SearchUnavailable) {
            [$available, $documents] = [false, null];
        }
        ['waiting' => $waiting, 'seconds' => $lag] = $this->lag();
        $last = Cache::get(Indexer::LAST_SYNC);

        return new IndexStatus(
            engine: (string) config('search.engine'),
            index: $index,
            available: $available,
            documents: $documents,
            liveAds: $this->ads->count($this->layout->marketId()),
            waiting: $waiting,
            lagSeconds: $lag,
            rebuilding: Cache::has(Indexer::REBUILDING),
            lastSyncAt: is_array($last) && is_int($last['at'] ?? null) ? CarbonImmutable::createFromTimestamp($last['at']) : null,
        );
    }

    /**
     * Only the waiting changes and the lag: what the minute's check needs, without the engine.
     *
     * @return array{waiting: int, seconds: int}
     */
    public function lag(): array
    {
        $oldest = QueuedChange::query()->min('changed_at');

        return [
            'waiting' => QueuedChange::query()->count(),
            'seconds' => is_string($oldest) ? (int) CarbonImmutable::parse($oldest, 'UTC')->diffInSeconds(now(), true) : 0,
        ];
    }
}
