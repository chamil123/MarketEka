<?php

declare(strict_types=1);

use App\Modules\Catalogue\Contracts\Categories;
use App\Modules\Catalogue\Contracts\Places;
use App\Modules\Identity\Contracts\StaffRole;
use App\Modules\Identity\Models\User;
use App\Modules\Listings\Actions\ListingStateMachine;
use App\Modules\Listings\Contracts\ListingLifecycle;
use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Listings\Contracts\SearchableAd;
use App\Modules\Listings\Contracts\SearchableAds;
use App\Modules\Listings\Models\Listing;
use App\Modules\Search\Actions\Indexer;
use App\Modules\Search\Actions\SearchKey;
use App\Modules\Search\Engine\ArrayEngine;
use App\Modules\Search\Engine\SearchEngine;
use App\Modules\Search\Models\QueuedChange;
use App\Modules\Trust\Contracts\Moderation;
use App\Modules\Trust\Contracts\Sanctions;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * The indexer (K-3-01, K-3-02): an ad enters the index when it goes live and leaves it when it
 * leaves the site, is held or deleted; a change on the site reaches it at once. Changes wait in
 * search_index_queue while the engine is down, and the lag raises an alert.
 */
const SEARCH_INDEX = 'test_listings_lk';

function engine(): ArrayEngine
{
    $engine = app(SearchEngine::class);
    assert($engine instanceof ArrayEngine);

    return $engine;
}

/** @return array<string, mixed>|null */
function indexed(Listing $ad): ?array
{
    return engine()->documents(SEARCH_INDEX)[$ad->id] ?? null;
}

function approvedAd(?User $seller = null, array $state = []): Listing
{
    $ad = sentForReview($seller ?? User::factory()->create(), $state);
    app(Moderation::class)->approve($ad->public_id, staffMember(StaffRole::Moderator)->id);

    return $ad->refresh();
}

it('indexes a posted ad when it is approved: its key fields in three languages, filters, and nothing private', function (): void {
    Storage::fake('media');
    signInMemberByCode()->assertOk();
    $id = (string) submitDraft(finishedCar())->assertCreated()->json('data.id');
    $ad = Listing::query()->where('public_id', $id)->firstOrFail();
    expect(indexed($ad))->toBeNull();

    app(ListingLifecycle::class)->approve($id, 1);

    $document = indexed($ad);
    $colombo = app(Places::class)->district('colombo');
    expect($document)->not->toBeNull()
        ->and($document['public_id'])->toBe($id)
        ->and($document['title'])->toBe('Toyota Axio 2017, one owner')
        ->and($document['key_title'])->toBe('toyota axio 2017, one ovner') // w folds to v, as in every query
        ->and($document['key_text'])->toBe(SearchKey::of('Well kept, full service record at the agent. Leasing cleared.'))
        ->and($document['price_minor'])->toBe(485_000_000)
        ->and($document['negotiable'])->toBeTrue()
        ->and($document['district_id'])->toBe($colombo?->id)
        ->and($document['attr'])->toMatchArray(['vehicle_brand' => 'toyota', 'vehicle_model' => 'toyota_axio', 'fuel' => 'petrol', 'year_made' => 2017, 'mileage_km' => 85000, 'registered_owner' => true])
        ->and($document['published_at'])->toBe($ad->refresh()->published_at?->getTimestamp());

    // The category above and the town, in all three languages, folded like a query will be.
    $labels = $document['key_labels'];
    foreach (app(Categories::class)->posting('cars')->path ?? [] as $names) {
        foreach ($names as $name) {
            expect($labels)->toContain(SearchKey::of($name));
        }
    }
    foreach ($colombo->names ?? [] as $name) {
        expect($labels)->toContain(SearchKey::of($name));
    }
    expect($labels)->toContain(SearchKey::of('Petrol'));

    // Never a phone number, the seller, or a private field.
    $flat = json_encode($document, JSON_UNESCAPED_UNICODE);
    expect($flat)->not->toContain('771234567')
        ->and($document)->not->toHaveKeys(['user_id', 'contact_phone_ids', 'private_values', 'chassis_number']);
});

it('drops an ad from the index when it leaves the site, and puts it back when it returns', function (): void {
    $ad = approvedAd();
    expect(indexed($ad))->not->toBeNull();

    app(ListingStateMachine::class)->pause($ad, $ad->user_id);
    expect(indexed($ad))->toBeNull();

    app(ListingStateMachine::class)->resume($ad->refresh(), $ad->user_id);
    expect(indexed($ad))->not->toBeNull();

    app(ListingStateMachine::class)->markSold($ad->refresh(), $ad->user_id);
    expect(indexed($ad))->toBeNull()
        ->and(QueuedChange::query()->count())->toBe(0);
});

it('drops an ad that is removed or deleted', function (): void {
    $removed = approvedAd();
    app(Moderation::class)->remove($removed->public_id, staffMember(StaffRole::Moderator)->id, 'P06', 'Copies of branded goods are not allowed.');
    expect(indexed($removed))->toBeNull();

    signInMemberByCode()->assertOk();
    $me = User::query()->orderByDesc('id')->firstOrFail();
    $deleted = approvedAd($me);
    test()->withHeaders(fromWebsite())->deleteJson("/api/v1/me/listings/{$deleted->public_id}")->assertNoContent();
    expect(indexed($deleted))->toBeNull();
});

it('leaves out the ads of a suspended seller while the suspension lasts', function (): void {
    $seller = User::factory()->create();
    $ad = approvedAd($seller);
    $staff = staffMember(StaffRole::Moderator);

    app(Sanctions::class)->suspend($seller->id, $staff->id, 'P06', 'Repeated copies of branded goods.', 7);
    expect(indexed($ad))->toBeNull();

    $sanction = app(Sanctions::class)->of($seller->id)[0];
    app(Sanctions::class)->lift($sanction->id, staffMember(StaffRole::Administrator)->id, 'The goods were original after all.');
    expect(indexed($ad))->not->toBeNull();
});

it('does not index an ad that is only in review or returned', function (): void {
    $ad = sentForReview(User::factory()->create());
    app(Moderation::class)->returnToSeller($ad->public_id, staffMember(StaffRole::Moderator)->id, 'C04', 'Photo 3 shows a phone number.');

    expect(engine()->documents(SEARCH_INDEX))->toBe([])
        ->and(QueuedChange::query()->count())->toBe(0);
});

it('keeps changes queued while the engine is down, alerts on the lag, and applies them when it is back', function (): void {
    Log::spy();
    engine()->down = true;
    $ad = approvedAd();

    expect(QueuedChange::query()->pluck('listing_id')->all())->toBe([$ad->id]);
    Log::shouldHaveReceived('warning')->withArgs(fn (string $message): bool => str_contains($message, 'Search index not updated'));

    $this->travel(6)->minutes();
    $this->artisan('search:sync')->assertFailed();
    $this->artisan('search:sync')->assertFailed();
    Log::shouldHaveReceived('critical')->once()->withArgs(fn (string $message, array $context): bool => $message === 'Search index is behind the ads' && $context['waiting'] === 1 && $context['lag_seconds'] >= 360);

    engine()->down = false;
    $this->artisan('search:sync')->assertSuccessful();
    expect(indexed($ad))->not->toBeNull()
        ->and(QueuedChange::query()->count())->toBe(0);
    $this->artisan('search:status')->assertSuccessful()->expectsOutputToContain('test_listings_lk');
});

it('keeps a change made while its ad was being indexed', function (): void {
    $ad = Listing::factory()->create(['status' => ListingStatus::Live, 'published_at' => now(), 'expires_at' => now()->addDays(60)]);
    $indexer = app(Indexer::class);
    $indexer->queue([$ad->id]);
    $first = QueuedChange::query()->sole();

    // Changed again before it was indexed: the same row, a new token, its first time kept (the lag).
    $this->travel(1)->minutes();
    $indexer->queue([$ad->id]);
    $again = QueuedChange::query()->sole();
    expect($again->token)->not->toBe($first->token)
        ->and($again->changed_at->equalTo($first->changed_at))->toBeTrue();

    // Changed once more while the indexer reads it: that change must not be lost with the row.
    $ads = app(SearchableAds::class);
    $reads = new ArrayObject;
    app()->instance(SearchableAds::class, new class($ads, $reads) implements SearchableAds
    {
        public function __construct(private SearchableAds $ads, private ArrayObject $reads) {}

        public function among(array $listingIds): array
        {
            $this->reads->append($listingIds);
            if (count($this->reads) === 1) {
                app(Indexer::class)->queue($listingIds);
            }

            return $this->ads->among($listingIds);
        }

        public function each(int $marketId, int $chunk, callable $each): int
        {
            return $this->ads->each($marketId, $chunk, $each);
        }

        public function count(int $marketId): int
        {
            return $this->ads->count($marketId);
        }

        public function shown(string $publicId, bool $orGone = false): ?SearchableAd
        {
            return $this->ads->shown($publicId, $orGone);
        }
    });

    expect(app(Indexer::class)->sync())->toBe(2)
        ->and($reads->getArrayCopy())->toBe([[$ad->id], [$ad->id]])
        ->and(indexed($ad))->not->toBeNull()
        ->and(QueuedChange::query()->count())->toBe(0);
});

it('indexes nothing when search is off', function (): void {
    $engine = engine();
    config(['search.engine' => 'null']);
    approvedAd();

    expect(QueuedChange::query()->count())->toBe(0)
        ->and($engine->log)->toBe([]);
    $this->artisan('search:sync')->assertSuccessful()->expectsOutputToContain('Search is off');
});

it('checks the index every minute', function (): void {
    $sync = collect(app(Schedule::class)->events())->first(fn (Event $event): bool => str_contains((string) $event->command, 'search:sync'));

    expect($sync?->expression)->toBe('* * * * *')
        ->and($sync?->withoutOverlapping)->toBeTrue();
});
