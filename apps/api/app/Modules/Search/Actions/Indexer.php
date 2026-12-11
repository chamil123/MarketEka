<?php

declare(strict_types=1);

namespace App\Modules\Search\Actions;

use App\Modules\Listings\Contracts\SearchableAd;
use App\Modules\Listings\Contracts\SearchableAds;
use App\Modules\Search\Contracts\SearchUnavailable;
use App\Modules\Search\Engine\SearchEngine;
use App\Modules\Search\Models\QueuedChange;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Keeps the index in step with the ads (K-3-02).
 *
 * `queue()` notes that ads changed (the listener calls it when an ad goes live, changes, leaves
 * the site or is held). `sync()` applies what waits, oldest first, in chunks: the ads search may
 * show are written whole, the others leave the index. A row goes only when the engine has
 * applied its change, and only if the ad did not change again meanwhile (its token).
 *
 * While a rebuild runs, `sync()` waits: what changed meanwhile is applied to the new index right
 * after the swap, so nothing is lost to the old one.
 */
final class Indexer
{
    public const string REBUILDING = 'search:rebuilding';

    public const string LAST_SYNC = 'search:last_sync';

    public function __construct(
        private readonly SearchEngine $engine,
        private readonly SearchableAds $ads,
        private readonly AdDocuments $documents,
        private readonly IndexLayout $layout,
    ) {}

    /** Search is on (SEARCH_ENGINE is not "null"). */
    public static function enabled(): bool
    {
        return config('search.engine') !== 'null';
    }

    /**
     * @param  list<int>  $listingIds
     */
    public function queue(array $listingIds): void
    {
        if (! self::enabled() || $listingIds === []) {
            return;
        }
        $now = now();
        $rows = array_map(static fn (int $id): array => ['listing_id' => $id, 'token' => (string) Str::ulid(), 'changed_at' => $now], array_values(array_unique($listingIds)));

        // A new token for an ad already waiting; its first change keeps its time (the lag).
        QueuedChange::query()->upsert($rows, ['listing_id'], ['token']);
    }

    /**
     * Applies the waiting changes until none is left, or $seconds have passed. Returns how many
     * ads it applied.
     *
     * @throws SearchUnavailable the changes stay queued for the next run
     */
    public function sync(int $seconds = 50): int
    {
        if (! self::enabled() || Cache::has(self::REBUILDING) || ! QueuedChange::query()->exists()) {
            return 0;
        }

        $index = $this->ensureIndex();
        $deadline = microtime(true) + $seconds;
        $applied = 0;

        do {
            $changes = QueuedChange::query()->orderBy('changed_at')->orderBy('listing_id')->limit((int) config('search.sync_chunk'))->get();
            if ($changes->isEmpty()) {
                break;
            }

            $ids = $changes->pluck('listing_id')->map(static fn (mixed $id): int => (int) $id)->all();
            $shown = array_values(array_filter($this->ads->among($ids), fn (SearchableAd $ad): bool => $ad->marketId === $this->layout->marketId()));
            $this->engine->upsert($index, array_map($this->documents->of(...), $shown));
            $this->engine->delete($index, array_values(array_diff($ids, array_map(static fn (SearchableAd $ad): int => $ad->listingId, $shown))));

            QueuedChange::query()->whereIn('token', $changes->pluck('token')->all())->delete();
            $applied += $changes->count();
            // How long the oldest of these waited (they come oldest first).
            $waited = (int) $changes->firstOrFail()->changed_at->diffInSeconds(now(), true);
            Cache::forever(self::LAST_SYNC, ['at' => now()->getTimestamp(), 'ads' => $changes->count(), 'lag' => $waited]);
        } while (microtime(true) < $deadline);

        return $applied;
    }

    /** The live index, created with its settings if it is not there yet (a first install). */
    private function ensureIndex(): string
    {
        $index = $this->layout->live();
        if (! $this->engine->exists($index)) {
            $this->engine->create($index);
            $this->engine->configure($index, $this->layout->settings());
        }

        return $index;
    }
}
