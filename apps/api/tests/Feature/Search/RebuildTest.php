<?php

declare(strict_types=1);

use App\Modules\Identity\Contracts\StaffRole;
use App\Modules\Identity\Models\User;
use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Listings\Models\Listing;
use App\Modules\Search\Actions\IndexLayout;
use App\Modules\Search\Actions\RebuildIndex;
use App\Modules\Search\Contracts\SearchUnavailable;
use App\Modules\Search\Engine\ArrayEngine;
use App\Modules\Search\Engine\EngineQuery;
use App\Modules\Search\Engine\EngineResult;
use App\Modules\Search\Engine\SearchEngine;
use App\Modules\Trust\Contracts\Moderation;

/**
 * The full rebuild (K-3-01, 10 §3.4 condition 3): from MySQL into a new index, swapped in at
 * once; the live index stays as it was if the new one is short.
 */
function searchEngine(): ArrayEngine
{
    $engine = app(SearchEngine::class);
    assert($engine instanceof ArrayEngine);

    return $engine;
}

function liveAd(array $state = []): Listing
{
    return Listing::factory()->create(['status' => ListingStatus::Live, 'published_at' => now(), 'expires_at' => now()->addDays(60), ...$state]);
}

it('builds a new index from the database and swaps it in, with its settings', function (): void {
    $this->freezeTime(); // the new index is named by the second it starts
    $shown = [liveAd(), liveAd(['title' => 'Honda Vezel 2016'])];
    liveAd(['held_at' => now()]);
    Listing::factory()->create(['status' => ListingStatus::Paused]);
    liveAd()->delete();
    // An ad the index has but the database no longer shows: a rebuild drops it.
    searchEngine()->upsert('test_listings_lk', [['id' => 999_999, 'public_id' => 'stale']]);

    $this->artisan('search:rebuild')->assertSuccessful()->expectsOutputToContain('2 ads');

    $documents = searchEngine()->documents('test_listings_lk');
    expect(array_keys($documents))->toBe(array_map(static fn (Listing $ad): int => $ad->id, $shown))
        ->and(searchEngine()->settings('test_listings_lk'))->toBe(app(IndexLayout::class)->settings())
        ->and(searchEngine()->indexes('test_'))->toBe(['test_listings_lk'])
        ->and(searchEngine()->log)->toContain('swap test_listings_lk test_listings_lk__'.now()->format('YmdHis'));
});

it('deletes the leftovers of a rebuild that stopped half-way', function (): void {
    liveAd();
    searchEngine()->create('test_listings_lk__20261127010000');

    app(RebuildIndex::class)->run();

    expect(searchEngine()->indexes('test_'))->toBe(['test_listings_lk']);
});

it('keeps the live index when the new one does not hold every ad', function (): void {
    liveAd();
    searchEngine()->upsert('test_listings_lk', [['id' => 1, 'public_id' => 'old']]);
    $real = searchEngine();
    // An engine that loses a document on the way.
    app()->instance(SearchEngine::class, new class($real) implements SearchEngine
    {
        public function __construct(private ArrayEngine $real) {}

        public function available(): bool
        {
            return true;
        }

        public function exists(string $index): bool
        {
            return $this->real->exists($index);
        }

        public function create(string $index): void
        {
            $this->real->create($index);
        }

        public function drop(string $index): void
        {
            $this->real->drop($index);
        }

        public function configure(string $index, array $settings): void
        {
            $this->real->configure($index, $settings);
        }

        public function upsert(string $index, array $documents): void
        {
            $this->real->upsert($index, array_slice($documents, 1));
        }

        public function delete(string $index, array $ids): void
        {
            $this->real->delete($index, $ids);
        }

        public function swap(string $a, string $b): void
        {
            $this->real->swap($a, $b);
        }

        public function count(string $index): int
        {
            return $this->real->count($index);
        }

        public function indexes(string $prefix): array
        {
            return $this->real->indexes($prefix);
        }

        public function search(string $index, EngineQuery $query): EngineResult
        {
            return $this->real->search($index, $query);
        }

        public function searchMany(string $index, array $queries): array
        {
            return $this->real->searchMany($index, $queries);
        }
    });

    expect(fn () => app(RebuildIndex::class)->run())->toThrow(SearchUnavailable::class, 'holds 0 of the 1 ads');
    expect(array_keys($real->documents('test_listings_lk')))->toBe([1])
        ->and($real->indexes('test_'))->toBe(['test_listings_lk']);
});

it('applies to the new index the changes made while it was being built', function (): void {
    $first = liveAd();
    $waiting = sentForReview(User::factory()->create());
    $staff = staffMember(StaffRole::Moderator);

    app(RebuildIndex::class)->run(function () use ($waiting, $staff): void {
        // Approved while the rebuild runs: its change waits, then reaches the swapped-in index.
        app(Moderation::class)->approve($waiting->public_id, $staff->id);
        expect(searchEngine()->documents('test_listings_lk'))->not->toHaveKey($waiting->id);
    });

    expect(array_keys(searchEngine()->documents('test_listings_lk')))->toBe([$first->id, $waiting->id]);
});

it('refuses to rebuild when search is off, or while another rebuild runs', function (): void {
    cache()->lock('search:rebuild', 60)->get();
    $this->artisan('search:rebuild')->assertFailed()->expectsOutputToContain('already running');

    config(['search.engine' => 'null']);
    expect(fn () => app(RebuildIndex::class)->run())->toThrow(RuntimeException::class, 'Search is off');
});
