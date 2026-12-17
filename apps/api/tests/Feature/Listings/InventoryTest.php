<?php

declare(strict_types=1);

use App\Modules\Business\Contracts\BusinessType;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessMember;
use App\Modules\Catalogue\Contracts\Markets;
use App\Modules\Identity\Contracts\Affiliations;
use App\Modules\Identity\Contracts\MemberKind;
use App\Modules\Identity\Models\User;
use App\Modules\Listings\Actions\EndingReminders;
use App\Modules\Listings\Actions\ScheduledDrafts;
use App\Modules\Listings\Contracts\ListingLifecycle;
use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Listings\Events\ListingEndingSoon;
use App\Modules\Listings\Models\Listing;
use App\Modules\Listings\Models\ListingDraft;
use App\Shared\Audit\AuditEntry;
use Illuminate\Support\Facades\Event;

/*
 * Inventory status, automatic renewal and posting later (K-5-07; BIZ-08, BIZ-09, LST-11):
 * "Reserved" keeps an ad on the site with a label; a business's ad can run again by itself when it
 * ends (free, BR3), up to a number of times; a finished new ad can be sent for review at a chosen
 * time, with every check of "Post".
 */

function inventoryAd(User $seller, array $state = []): Listing
{
    return Listing::factory()->create(['user_id' => $seller->id, 'status' => ListingStatus::Live, 'published_at' => now()->subDays(3), 'expires_at' => now()->addDays(57), ...$state]);
}

it('lets a seller mark a live or paused ad reserved: it stays on the site, labelled', function (): void {
    signInMemberByCode()->assertOk();
    $seller = User::query()->latest('id')->firstOrFail();
    $ad = inventoryAd($seller);

    $mine = test()->withHeaders(fromWebsite())->postJson("/api/v1/me/listings/{$ad->public_id}/reserved", ['reserved' => true])->assertOk();
    expect($mine->json('data.reserved'))->toBeTrue()
        ->and($mine->json('data.status'))->toBe('live')
        ->and($mine->json('data.actions.reserve'))->toBeTrue();
    expect(test()->getJson("/api/v1/ads/{$ad->public_id}")->assertOk()->json('data.reserved'))->toBeTrue();

    test()->withHeaders(fromWebsite())->postJson("/api/v1/me/listings/{$ad->public_id}/reserved", ['reserved' => false])->assertOk()->assertJsonPath('data.reserved', false);

    // Sold: nothing is held any more, and it cannot be reserved.
    test()->withHeaders(fromWebsite())->postJson("/api/v1/me/listings/{$ad->public_id}/reserved", ['reserved' => true])->assertOk();
    test()->withHeaders(fromWebsite())->postJson("/api/v1/me/listings/{$ad->public_id}/sold")->assertOk();
    expect($ad->refresh()->reserved_at)->toBeNull();
    test()->withHeaders(fromWebsite())->postJson("/api/v1/me/listings/{$ad->public_id}/reserved", ['reserved' => true])->assertConflict()->assertJsonPath('error.code', 'flag_not_switchable');

    // Another member's ad is not found.
    $other = inventoryAd(User::factory()->create());
    test()->withHeaders(fromWebsite())->postJson("/api/v1/me/listings/{$other->public_id}/reserved", ['reserved' => true])->assertNotFound();
});

it('lets a business\'s team mark ads reserved and set them to renew by themselves, audited', function (): void {
    config(['features.business_accounts.default' => true]);
    $owner = User::factory()->withPhone('+94771140001')->create(['kind' => MemberKind::Trader]);
    $business = Business::query()->create([
        'market_id' => app(Markets::class)->default()->id, 'owner_user_id' => $owner->id, 'name' => 'Lanka Motors', 'slug' => 'lanka-motors',
        'type' => BusinessType::Company, 'registration_no' => 'PV/1400', 'verification_status' => 'verified', 'verified_at' => now(), 'status' => 'active',
    ]);
    BusinessMember::query()->create(['business_id' => $business->id, 'user_id' => $owner->id, 'role' => BusinessMember::OWNER, 'created_at' => now()]);
    $agent = User::factory()->withPhone('+94771140002')->create();
    BusinessMember::query()->create(['business_id' => $business->id, 'user_id' => $agent->id, 'role' => 'agent', 'invited_by' => $owner->id, 'created_at' => now()]);
    app(Affiliations::class)->join($agent->id, $business->id);
    $ownerAd = inventoryAd($owner, ['seller_kind' => 'trader']);
    $agentAd = inventoryAd($agent, ['seller_kind' => 'trader']);
    $ended = inventoryAd($owner, ['seller_kind' => 'trader', 'status' => ListingStatus::Expired, 'expires_at' => now()->subDay()]);
    test()->actingAs($owner);

    $list = test()->withHeaders(fromWebsite())->getJson('/api/v1/me/business/ads')->assertOk();
    expect(collect($list->json('data'))->firstWhere('id', $ownerAd->public_id))->toMatchArray(['reserved' => false, 'auto_renew' => false])
        ->and(collect($list->json('data'))->firstWhere('id', $ended->public_id)['actions'])->toMatchArray(['reserved' => false, 'auto_renew' => false]);

    $answer = test()->withHeaders(fromWebsite())->postJson('/api/v1/me/business/ads/flags', ['flag' => 'auto_renew', 'on' => true, 'ads' => [$ownerAd->public_id, $agentAd->public_id, $ended->public_id]])->assertOk();
    expect($answer->json('meta'))->toBe(['done' => 2, 'failed' => 1])
        ->and($answer->json('data.2.error.code'))->toBe('flag_not_switchable')
        ->and($ownerAd->refresh()->auto_renew)->toBeTrue()
        ->and($agentAd->refresh()->auto_renew)->toBeTrue();
    test()->withHeaders(fromWebsite())->postJson('/api/v1/me/business/ads/flags', ['flag' => 'reserved', 'on' => true, 'ads' => [$agentAd->public_id]])->assertOk()->assertJsonPath('meta.done', 1);
    expect($agentAd->refresh()->reserved_at)->not->toBeNull()
        ->and(AuditEntry::query()->where('action', 'business.ads.flagged')->count())->toBe(2);

    // An agent manages only their own: the owner's ad is not found.
    app('auth')->forgetGuards();
    test()->actingAs($agent);
    test()->withHeaders(fromWebsite())->postJson('/api/v1/me/business/ads/flags', ['flag' => 'reserved', 'on' => true, 'ads' => [$ownerAd->public_id]])->assertOk()->assertJsonPath('data.0.error.code', 'not_found');
});

it('runs a business\'s ad again by itself when it ends, up to the configured times, without reminders', function (): void {
    Event::fake([ListingEndingSoon::class]);
    config(['listings.auto_renew.max' => 2]);
    $trader = User::factory()->create(['kind' => MemberKind::Trader]);
    $renewing = inventoryAd($trader, ['seller_kind' => 'trader', 'auto_renew' => true, 'expires_at' => now()->addDays(3)]);
    $private = inventoryAd(User::factory()->create(), ['auto_renew' => true, 'expires_at' => now()->addDays(3)]);

    app(EndingReminders::class)->send();
    Event::assertDispatched(ListingEndingSoon::class, fn (ListingEndingSoon $event): bool => $event->listingId === $private->id);
    Event::assertNotDispatched(ListingEndingSoon::class, fn (ListingEndingSoon $event): bool => $event->listingId === $renewing->id);

    $this->travel(4)->days();
    app(ListingLifecycle::class)->expireDue();
    $renewing->refresh();
    expect($renewing->status)->toBe(ListingStatus::Live)
        ->and($renewing->expires_at->greaterThan(now()->addDays(50)))->toBeTrue()
        ->and($renewing->auto_renewals)->toBe(1)
        ->and($renewing->renewed_count)->toBe(1)
        ->and($private->refresh()->status)->toBe(ListingStatus::Expired);

    $this->travel(61)->days();
    app(ListingLifecycle::class)->expireDue();
    expect($renewing->refresh()->auto_renewals)->toBe(2)->and($renewing->status)->toBe(ListingStatus::Live);

    // The count is reached: it ends as any ad does.
    $this->travel(61)->days();
    app(ListingLifecycle::class)->expireDue();
    expect($renewing->refresh()->status)->toBe(ListingStatus::Expired);
});

it('sends a finished new ad for review at the time chosen, with every check of posting', function (): void {
    signInMemberByCode()->assertOk();
    $draft = finishedCar();

    $at = now()->addHour()->startOfMinute();
    $scheduled = test()->withHeaders(fromWebsite())->putJson("/api/v1/posting/drafts/{$draft}/schedule", ['at' => $at->toIso8601String()])->assertOk();
    expect($scheduled->json('data.schedule.at'))->toBe($at->utc()->toIso8601ZuluString())
        ->and($scheduled->json('data.schedule.failed'))->toBeNull();

    test()->withHeaders(fromWebsite())->putJson("/api/v1/posting/drafts/{$draft}/schedule", ['at' => now()->addMinutes(2)->toIso8601String()])->assertStatus(422)->assertJsonPath('error.fields.at.0', fn (string $m): bool => str_contains($m, '10'));
    test()->withHeaders(fromWebsite())->putJson("/api/v1/posting/drafts/{$draft}/schedule", ['at' => now()->addDays(31)->toIso8601String()])->assertStatus(422);

    expect(app(ScheduledDrafts::class)->sendDue())->toBe(0);
    $this->travel(61)->minutes();
    expect(app(ScheduledDrafts::class)->sendDue())->toBe(1)
        ->and(ListingDraft::query()->where('public_id', $draft)->exists())->toBeFalse()
        ->and(Listing::query()->latest('id')->firstOrFail()->status)->toBe(ListingStatus::PendingReview);

    // An unfinished draft cannot be timed; nor can a change to an ad.
    $unfinished = newDraft();
    test()->withHeaders(fromWebsite())->putJson("/api/v1/posting/drafts/{$unfinished}/schedule", ['at' => now()->addHour()->toIso8601String()])->assertStatus(422)->assertJsonPath('error.code', 'schedule_incomplete');
});

it('keeps the reason when a timed draft cannot be sent, and lets the seller take the time away', function (): void {
    signInMemberByCode()->assertOk();
    $draft = finishedCar();
    test()->withHeaders(fromWebsite())->putJson("/api/v1/posting/drafts/{$draft}/schedule", ['at' => now()->addHour()->toIso8601String()])->assertOk();
    // The same ad is posted by hand meanwhile: the timed one would repeat it.
    submitDraft(finishedCar())->assertCreated();

    $this->travel(2)->hours();
    expect(app(ScheduledDrafts::class)->sendDue())->toBe(0);
    $shown = test()->withHeaders(fromWebsite())->getJson("/api/v1/posting/drafts/{$draft}")->assertOk();
    expect($shown->json('data.schedule.at'))->toBeNull()
        ->and($shown->json('data.schedule.failed.code'))->toBe('duplicate_ad');

    $other = finishedCar(['title' => 'Honda Vezel 2016, hybrid']);
    test()->withHeaders(fromWebsite())->putJson("/api/v1/posting/drafts/{$other}/schedule", ['at' => now()->addHour()->toIso8601String()])->assertOk();
    test()->withHeaders(fromWebsite())->putJson("/api/v1/posting/drafts/{$other}/schedule", ['at' => null])->assertOk()->assertJsonPath('data.schedule.at', null);
});
