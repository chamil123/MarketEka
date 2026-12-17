<?php

declare(strict_types=1);

use App\Modules\Business\Contracts\BusinessType;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessMember;
use App\Modules\Catalogue\Contracts\AdType;
use App\Modules\Catalogue\Contracts\Categories;
use App\Modules\Catalogue\Contracts\Markets;
use App\Modules\Identity\Contracts\Affiliations;
use App\Modules\Identity\Contracts\MemberKind;
use App\Modules\Identity\Models\User;
use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Listings\Events\ListingUpdated;
use App\Modules\Listings\Models\Listing;
use App\Modules\Listings\Models\ListingDraft;
use App\Modules\Listings\Models\ListingPriceChange;
use App\Modules\Listings\Models\ListingStatusChange;
use App\Shared\Audit\ActorType;
use App\Shared\Audit\AuditEntry;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;

/*
 * A business's ads and its team's tools on many at once (K-5-05, BIZ-06; 09 §5.10 "Ads"; 08 §10):
 * the owner and the managers manage every ad of the team, an agent their own. Pause, put back on
 * the site, mark sold and renew follow the seller's own rules, ad by ad, and the history names who
 * in the team made the move; a new price shows at once, read as typed, as when the seller changes
 * it (D17).
 */

beforeEach(function (): void {
    config(['features.business_accounts.default' => true]);
    $this->owner = User::factory()->withPhone('+94771120001')->create(['display_name' => 'Nimal Perera', 'kind' => MemberKind::Trader]);
    $this->business = adsShop($this->owner);
    $this->manager = User::factory()->withPhone('+94771120002')->create(['display_name' => 'Sunil Fernando']);
    $this->agent = User::factory()->withPhone('+94771120003')->create(['display_name' => 'Kamal Silva']);
    adsTeammate($this->business, $this->manager, 'manager');
    adsTeammate($this->business, $this->agent, 'agent');

    $this->ownerAd = adOfTeam($this->owner, ['title' => 'Toyota Axio 2017']);
    $this->agentAd = adOfTeam($this->agent, ['title' => 'Honda Fit 2014']);
    $this->pausedAd = adOfTeam($this->agent, ['title' => 'Suzuki Wagon R 2018', 'status' => ListingStatus::Paused]);
    $this->endedAd = adOfTeam($this->owner, ['title' => 'Nissan Leaf 2016', 'status' => ListingStatus::Expired, 'expires_at' => now()->subDay()]);
});

function adsShop(User $owner, string $status = 'verified'): Business
{
    $business = Business::query()->create([
        'market_id' => app(Markets::class)->default()->id, 'owner_user_id' => $owner->id, 'name' => 'Lanka Motors',
        'slug' => 'lanka-motors-'.$owner->id, 'type' => BusinessType::Company, 'registration_no' => 'PV/'.$owner->id.'55',
        'verification_status' => $status, 'verified_at' => $status === 'verified' ? now() : null, 'status' => 'active',
    ]);
    BusinessMember::query()->create(['business_id' => $business->id, 'user_id' => $owner->id, 'role' => BusinessMember::OWNER, 'created_at' => now()]);

    return $business;
}

function adsTeammate(Business $business, User $member, string $role): void
{
    BusinessMember::query()->create(['business_id' => $business->id, 'user_id' => $member->id, 'role' => $role, 'invited_by' => $business->owner_user_id, 'created_at' => now()]);
    app(Affiliations::class)->join($member->id, $business->id);
}

/** A live car ad of the seller, Rs. 4,850,000, unless `$state` says otherwise. */
function adOfTeam(User $seller, array $state = []): Listing
{
    return Listing::factory()->create([
        'user_id' => $seller->id, 'status' => ListingStatus::Live, 'published_at' => now()->subDays(3), 'expires_at' => now()->addDays(57), ...$state,
    ]);
}

/** Acts as the member without a sign-in code: many switches stay under the code limits. */
function adsAs(User $member): void
{
    app('auth')->forgetGuards();
    test()->actingAs($member);
}

function teamAds(string $query = ''): TestResponse
{
    return test()->withHeaders(fromWebsite())->getJson('/api/v1/me/business/ads'.$query);
}

/** @param list<Listing> $ads */
function moveAds(string $move, array $ads): TestResponse
{
    return test()->withHeaders(fromWebsite())->postJson('/api/v1/me/business/ads/moves', ['move' => $move, 'ads' => array_map(static fn (Listing $ad): string => $ad->public_id, $ads)]);
}

/** @param list<array{ad: string, price: string|null, confirmed?: bool}> $prices */
function priceAds(array $prices): TestResponse
{
    return test()->withHeaders(fromWebsite())->postJson('/api/v1/me/business/ads/prices', ['prices' => $prices]);
}

it('lists every ad of the team for the owner and the managers, and only their own for an agent', function (): void {
    adsAs($this->owner);
    $all = teamAds()->assertOk();
    expect($all->json('meta.total'))->toBe(4)
        ->and($all->json('meta.whole_team'))->toBeTrue()
        ->and($all->json('meta.counts'))->toMatchArray(['all' => 4, 'live' => 2, 'paused' => 1, 'expired' => 1, 'sold' => 0])
        ->and(collect($all->json('meta.team'))->pluck('role')->all())->toBe(['owner', 'manager', 'agent'])
        ->and($all->json('meta.bulk_max'))->toBe(50)
        ->and($all->json('meta.categories'))->toHaveCount(1);
    $agentRow = collect($all->json('data'))->firstWhere('id', $this->agentAd->public_id);
    expect($agentRow['seller'])->toMatchArray(['name' => 'Kamal Silva', 'you' => false])
        ->and($agentRow['actions'])->toBe(['pause' => true, 'resume' => false, 'sold' => true, 'renew' => false, 'price' => true, 'reserved' => true, 'auto_renew' => false])
        ->and($agentRow['shown'])->toBeTrue()
        ->and(collect($all->json('data'))->firstWhere('id', $this->endedAd->public_id)['actions'])->toBe(['pause' => false, 'resume' => false, 'sold' => false, 'renew' => true, 'price' => false, 'reserved' => false, 'auto_renew' => false]);

    adsAs($this->manager);
    expect(teamAds()->assertOk()->json('meta.total'))->toBe(4);

    adsAs($this->agent);
    $own = teamAds()->assertOk();
    expect(collect($own->json('data'))->pluck('id')->sort()->values()->all())->toBe(collect([$this->agentAd->public_id, $this->pausedAd->public_id])->sort()->values()->all())
        ->and($own->json('meta.whole_team'))->toBeFalse()
        ->and($own->json('meta.team'))->toBe([])
        ->and($own->json('meta.counts.all'))->toBe(2)
        ->and($own->json('data.0.seller.you'))->toBeTrue();
});

it('filters by status, category, team member and words in the title, and leaves drafts out', function (): void {
    $rent = adOfTeam($this->agent, ['title' => 'Annex in Nugegoda', 'ad_type' => AdType::Rent, 'category_id' => app(Categories::class)->posting('houses-rent')->categoryId]);
    adOfTeam($this->owner, ['title' => 'A draft', 'status' => ListingStatus::Draft]);
    adsAs($this->owner);

    expect(collect(teamAds('?status=paused')->assertOk()->json('data'))->pluck('id')->all())->toBe([$this->pausedAd->public_id])
        ->and(collect(teamAds('?category=houses-rent')->json('data'))->pluck('id')->all())->toBe([$rent->public_id])
        ->and(collect(teamAds('?member='.$this->agent->public_id)->json('data'))->pluck('id')->sort()->values()->all())
        ->toBe(collect([$this->agentAd->public_id, $this->pausedAd->public_id, $rent->public_id])->sort()->values()->all())
        ->and(collect(teamAds('?q=honda')->json('data'))->pluck('id')->all())->toBe([$this->agentAd->public_id])
        ->and(teamAds('?q=50%25')->json('data'))->toBe([])
        ->and(teamAds()->json('meta.counts.all'))->toBe(5)
        ->and(collect(teamAds()->json('meta.categories'))->pluck('slug')->sort()->values()->all())->toBe(['cars', 'houses-rent']);

    // An agent cannot see a colleague's ads by naming them.
    adsAs($this->agent);
    expect(teamAds('?member='.$this->owner->public_id)->assertOk()->json('data'))->toBe([]);

    teamAds('?status=draft')->assertUnprocessable()->assertJsonPath('error.code', 'validation_failed');
});

it('pauses, puts back, marks sold and renews ad by ad, naming the team member in the history', function (): void {
    adsAs($this->manager);
    $paused = moveAds('pause', [$this->ownerAd, $this->agentAd, $this->pausedAd])->assertOk();
    expect($paused->json('meta'))->toBe(['done' => 2, 'failed' => 1])
        ->and(collect($paused->json('data'))->firstWhere('id', $this->pausedAd->public_id)['error']['code'])->toBe('listing_move_not_allowed')
        ->and($this->ownerAd->refresh()->status)->toBe(ListingStatus::Paused)
        ->and($this->agentAd->refresh()->status)->toBe(ListingStatus::Paused)
        ->and($this->agentAd->expires_at->isFuture())->toBeTrue();

    $change = ListingStatusChange::query()->where('listing_id', $this->agentAd->id)->latest('id')->first();
    expect($change->actor_type)->toBe(ActorType::User)->and($change->actor_id)->toBe($this->manager->id);
    $audit = AuditEntry::query()->where('action', 'business.ads.moved')->sole();
    expect($audit->actor_id)->toBe($this->manager->id)
        ->and($audit->subject_id)->toBe((string) $this->business->id)
        ->and($audit->after)->toBe(['move' => 'pause', 'ads' => [$this->ownerAd->public_id, $this->agentAd->public_id]]);

    expect(moveAds('resume', [$this->agentAd])->assertOk()->json('data.0.status'))->toBe('live');
    expect(moveAds('sold', [$this->agentAd, $this->pausedAd])->assertOk()->json('meta.done'))->toBe(2)
        ->and($this->pausedAd->refresh()->status)->toBe(ListingStatus::Sold)
        ->and($this->pausedAd->sold_at)->not->toBeNull();

    $renewed = moveAds('renew', [$this->endedAd])->assertOk();
    expect($renewed->json('data.0.done'))->toBeTrue()
        ->and($this->endedAd->refresh()->status)->toBe(ListingStatus::Live)
        ->and($this->endedAd->expires_at->isFuture())->toBeTrue()
        ->and($this->endedAd->renewed_count)->toBe(1);

    // The seller sees who in the team made the change, on their ad's status page; their own moves name no one.
    adsAs($this->agent);
    $history = test()->withHeaders(fromWebsite())->getJson("/api/v1/me/listings/{$this->pausedAd->public_id}")->assertOk()->json('data.history');
    expect(end($history))->toMatchArray(['status' => 'sold', 'by_team' => ['name' => 'Sunil Fernando']]);
    $own = adOfTeam($this->agent, ['title' => 'Toyota Vitz 2016']);
    $mine = test()->withHeaders(fromWebsite())->postJson("/api/v1/me/listings/{$own->public_id}/pause")->assertOk()->json('data.history');
    expect(end($mine))->toMatchArray(['status' => 'paused', 'by_team' => null]);
});

it('never renews an ad that ended while paused when it is put back, and never moves it twice', function (): void {
    $this->pausedAd->update(['expires_at' => now()->subHour()]);
    adsAs($this->owner);
    expect(teamAds('?status=paused')->json('data.0.actions.resume'))->toBeFalse();

    $answer = moveAds('resume', [$this->pausedAd])->assertOk();
    expect($answer->json('data.0'))->toMatchArray(['done' => false, 'status' => null])
        ->and($answer->json('data.0.error.code'))->toBe('listing_move_not_allowed')
        ->and($this->pausedAd->refresh()->status)->toBe(ListingStatus::Paused);
    // A renewal is for an ended ad, not one that is live.
    expect(moveAds('renew', [$this->ownerAd])->json('data.0.error.code'))->toBe('listing_move_not_allowed')
        ->and($this->ownerAd->refresh()->renewed_count)->toBe(0)
        ->and(AuditEntry::query()->where('action', 'business.ads.moved')->exists())->toBeFalse();
});

it('keeps an agent to their own ads, and everyone to their business\'s', function (): void {
    $stranger = User::factory()->withPhone('+94771120009')->create();
    $outside = adOfTeam($stranger, ['title' => 'Mazda Axela 2015']);

    adsAs($this->agent);
    $answer = moveAds('pause', [$this->ownerAd, $this->agentAd])->assertOk();
    expect(collect($answer->json('data'))->firstWhere('id', $this->ownerAd->public_id)['error']['code'])->toBe('not_found')
        ->and($this->ownerAd->refresh()->status)->toBe(ListingStatus::Live)
        ->and($this->agentAd->refresh()->status)->toBe(ListingStatus::Paused);
    expect(priceAds([['ad' => $this->ownerAd->public_id, 'price' => '10 lakhs']])->json('data.0.error.code'))->toBe('not_found')
        ->and($this->ownerAd->refresh()->price_minor)->toBe(485_000_000);

    adsAs($this->owner);
    expect(moveAds('pause', [$outside])->json('data.0.error.code'))->toBe('not_found')
        ->and($outside->refresh()->status)->toBe(ListingStatus::Live);
});

it('gives new prices at once, read as typed, kept in the price history and sent to search', function (): void {
    Event::fake([ListingUpdated::class]);
    adsAs($this->owner);
    $answer = priceAds([
        ['ad' => $this->agentAd->public_id, 'price' => '45 lakhs'],
        ['ad' => $this->pausedAd->public_id, 'price' => 'Rs. 3,950,000'],
        ['ad' => $this->ownerAd->public_id, 'price' => '4850000'],
    ])->assertOk();

    expect($answer->json('meta'))->toBe(['done' => 3, 'failed' => 0])
        ->and($answer->json('data.0'))->toMatchArray(['done' => true, 'changed' => true, 'status' => 'live', 'price' => ['amount_minor' => 450_000_000, 'currency' => 'LKR'], 'error' => null])
        ->and($answer->json('data.2.changed'))->toBeFalse()
        ->and($this->agentAd->refresh()->price_minor)->toBe(450_000_000)
        ->and($this->agentAd->status)->toBe(ListingStatus::Live)
        ->and($this->pausedAd->refresh()->price_minor)->toBe(395_000_000)
        ->and(ListingPriceChange::query()->where('listing_id', $this->agentAd->id)->orderBy('id')->pluck('price_minor')->all())->toBe([485_000_000, 450_000_000])
        ->and(ListingPriceChange::query()->where('listing_id', $this->ownerAd->id)->count())->toBe(1);
    Event::assertDispatchedTimes(ListingUpdated::class, 2);
    expect(AuditEntry::query()->where('action', 'business.ads.prices_changed')->sole()->after)
        ->toBe(['prices' => [$this->agentAd->public_id => 450_000_000, $this->pausedAd->public_id => 395_000_000]]);
});

it('asks to confirm an unusual price, refuses one it cannot read, and changes only ads on the site or paused', function (): void {
    $min = app(Categories::class)->posting('cars')->priceMinMinor;
    expect($min)->not->toBeNull();
    $low = (string) intdiv((int) $min, 200);
    $waiting = adOfTeam($this->agent, ['title' => 'Kia Picanto 2019', 'status' => ListingStatus::PendingReview]);
    $wanted = adOfTeam($this->agent, ['title' => 'Wanted: a Prius', 'ad_type' => AdType::Wanted, 'price_minor' => 500_000_000]);
    adsAs($this->owner);

    $answer = priceAds([
        ['ad' => $this->agentAd->public_id, 'price' => $low],
        ['ad' => $this->ownerAd->public_id, 'price' => 'about forty'],
        ['ad' => $this->pausedAd->public_id, 'price' => ''],
        ['ad' => $waiting->public_id, 'price' => '30 lakhs'],
        ['ad' => $wanted->public_id, 'price' => null],
    ])->assertOk();
    $errors = collect($answer->json('data'))->mapWithKeys(static fn (array $row): array => [$row['id'] => $row['error']['code'] ?? null])->all();
    expect($errors)->toBe([
        $this->agentAd->public_id => 'price_unusual',
        $this->ownerAd->public_id => 'price_unreadable',
        $this->pausedAd->public_id => 'price_required',
        $waiting->public_id => 'price_not_changeable',
        $wanted->public_id => null,
    ])
        ->and($answer->json('data.0.error.message'))->toContain('unusual')
        ->and($this->agentAd->refresh()->price_minor)->toBe(485_000_000)
        ->and($wanted->refresh()->price_minor)->toBeNull();

    expect(priceAds([['ad' => $this->agentAd->public_id, 'price' => $low, 'confirmed' => true]])->json('data.0.done'))->toBeTrue()
        ->and($this->agentAd->refresh()->price_minor)->toBe((int) $low * 100);
});

it('carries a new price into a change the seller has open, so saving it later keeps the price', function (): void {
    adsAs($this->agent);
    $draftId = test()->withHeaders(fromWebsite())->postJson("/api/v1/me/listings/{$this->agentAd->public_id}/edit")->assertCreated()->json('data.id');

    adsAs($this->manager);
    priceAds([['ad' => $this->agentAd->public_id, 'price' => '46 lakhs']])->assertOk()->assertJsonPath('data.0.done', true);

    $details = ListingDraft::query()->where('public_id', $draftId)->sole()->payload['details'];
    expect($details['price_minor'])->toBe(460_000_000)->and($details['price_confirmed'])->toBeTrue();
});

it('is for a verified business\'s team only, while business accounts are on', function (): void {
    $private = User::factory()->withPhone('+94771120008')->create();
    adsAs($private);
    teamAds()->assertNotFound()->assertJsonPath('error.code', 'no_team');
    moveAds('pause', [$this->ownerAd])->assertNotFound()->assertJsonPath('error.code', 'no_team');

    $this->business->update(['verification_status' => 'pending', 'verified_at' => null]);
    adsAs($this->owner);
    teamAds()->assertStatus(409)->assertJsonPath('error.code', 'business_not_verified')
        ->assertJsonPath('error.message', 'The team\'s tools for its ads come once your business is verified.');
    priceAds([['ad' => $this->ownerAd->public_id, 'price' => '40 lakhs']])->assertStatus(409);

    config(['features.business_accounts.default' => false]);
    teamAds()->assertStatus(503)->assertJsonPath('error.code', 'feature_off');
});

it('takes no more ads at once than bulk_max, and only the moves it knows', function (): void {
    config(['members.ads.bulk_max' => 2]);
    adsAs($this->owner);
    moveAds('pause', [$this->ownerAd, $this->agentAd, $this->pausedAd])->assertUnprocessable()->assertJsonValidationErrorFor('ads', 'error.fields');
    moveAds('delete', [$this->ownerAd])->assertUnprocessable()->assertJsonValidationErrorFor('move', 'error.fields');
    test()->withHeaders(fromWebsite())->postJson('/api/v1/me/business/ads/moves', ['move' => 'pause', 'ads' => [$this->ownerAd->public_id, $this->ownerAd->public_id]])
        ->assertUnprocessable();
    priceAds([['ad' => $this->ownerAd->public_id]])->assertUnprocessable();
    expect($this->ownerAd->refresh()->status)->toBe(ListingStatus::Live);
});

it('stops a member who leaves the team at once, and their ads leave the team\'s list', function (): void {
    BusinessMember::query()->where('user_id', $this->agent->id)->delete();
    app(Affiliations::class)->leave($this->agent->id);

    adsAs($this->agent);
    teamAds()->assertNotFound()->assertJsonPath('error.code', 'no_team');

    adsAs($this->owner);
    expect(teamAds()->json('meta.total'))->toBe(2)
        ->and(moveAds('pause', [$this->agentAd])->json('data.0.error.code'))->toBe('not_found')
        ->and($this->agentAd->refresh()->status)->toBe(ListingStatus::Live);
});
