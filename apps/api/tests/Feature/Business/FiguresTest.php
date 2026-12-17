<?php

declare(strict_types=1);

use App\Modules\Business\Contracts\BusinessType;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessMember;
use App\Modules\Catalogue\Contracts\Markets;
use App\Modules\Identity\Contracts\Affiliations;
use App\Modules\Identity\Contracts\MemberKind;
use App\Modules\Identity\Models\User;
use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Listings\Models\Listing;
use App\Modules\Listings\Models\ListingDailyStat;
use Carbon\CarbonImmutable;
use Illuminate\Testing\TestResponse;

/*
 * A business's analytics (K-5-08, BIZ-04; 09 §5.10 "Analytics"): figures by period with the days
 * before to compare, each day's views and contacts, the ads by views beside their category's
 * average, and the live ads seen but never contacted. The owner and managers see the whole team,
 * an agent their own ads.
 */

beforeEach(function (): void {
    config(['features.business_accounts.default' => true]);
    $this->owner = User::factory()->withPhone('+94771130001')->create(['display_name' => 'Nimal Perera', 'kind' => MemberKind::Trader]);
    $this->business = Business::query()->create([
        'market_id' => app(Markets::class)->default()->id, 'owner_user_id' => $this->owner->id, 'name' => 'Lanka Motors',
        'slug' => 'lanka-motors-figures', 'type' => BusinessType::Company, 'registration_no' => 'PV/77001',
        'verification_status' => 'verified', 'verified_at' => now(), 'status' => 'active',
    ]);
    BusinessMember::query()->create(['business_id' => $this->business->id, 'user_id' => $this->owner->id, 'role' => BusinessMember::OWNER, 'created_at' => now()]);
    $this->agent = User::factory()->withPhone('+94771130002')->create(['display_name' => 'Kamal Silva']);
    BusinessMember::query()->create(['business_id' => $this->business->id, 'user_id' => $this->agent->id, 'role' => 'agent', 'invited_by' => $this->owner->id, 'created_at' => now()]);
    app(Affiliations::class)->join($this->agent->id, $this->business->id);

    $this->busy = figuresAd($this->owner, ['title' => 'Toyota Axio 2017']);
    $this->quiet = figuresAd($this->agent, ['title' => 'Honda Fit 2014', 'category_id' => $this->busy->category_id]);
    $this->unseen = figuresAd($this->owner, ['title' => 'Nissan Leaf 2016', 'category_id' => $this->busy->category_id]);
    $this->stranger = figuresAd(User::factory()->create(), ['category_id' => $this->busy->category_id]);
});

function figuresAd(User $seller, array $state = []): Listing
{
    return Listing::factory()->create(['user_id' => $seller->id, 'status' => ListingStatus::Live, 'published_at' => now()->subDays(60), 'expires_at' => now()->addDays(20), ...$state]);
}

/** A day of figures, `$daysAgo` Sri Lanka days before today. */
function figuresDay(Listing $ad, int $daysAgo, array $counts): void
{
    $date = CarbonImmutable::now('Asia/Colombo')->subDays($daysAgo)->toDateString();
    ListingDailyStat::query()->create(['listing_id' => $ad->id, 'date' => $date, 'views' => 0, 'reveals' => 0, 'whatsapp_clicks' => 0, 'chats' => 0, 'favourites' => 0, ...$counts]);
}

function figuresOf(User $member, string $query = ''): TestResponse
{
    app('auth')->forgetGuards();
    test()->actingAs($member);

    return test()->withHeaders(fromWebsite())->getJson('/api/v1/me/business/figures'.$query);
}

it('gives the owner the whole team\'s figures, with the days before, each day, the ads by views and the quiet ones', function (): void {
    figuresDay($this->busy, 0, ['views' => 40, 'reveals' => 3, 'chats' => 2, 'favourites' => 4]);
    figuresDay($this->busy, 5, ['views' => 20, 'whatsapp_clicks' => 1]);
    figuresDay($this->quiet, 2, ['views' => 12]);
    // Before the period: counted in `previous` only.
    figuresDay($this->busy, 40, ['views' => 30, 'reveals' => 1]);
    // Another seller's ad of the same category: in the category's average, not in the totals.
    figuresDay($this->stranger, 1, ['views' => 8]);

    $figures = figuresOf($this->owner)->assertOk();

    expect($figures->json('data.days'))->toBe(30)
        ->and($figures->json('data.to'))->toBe(CarbonImmutable::now('Asia/Colombo')->toDateString())
        ->and($figures->json('data.totals'))->toBe(['views' => 72, 'reveals' => 3, 'whatsapp' => 1, 'chats' => 2, 'saves' => 4, 'contacts' => 6])
        ->and($figures->json('data.previous'))->toMatchArray(['views' => 30, 'contacts' => 1])
        ->and($figures->json('data.series'))->toHaveCount(30)
        ->and($figures->json('data.series.29'))->toMatchArray(['views' => 40, 'contacts' => 5])
        ->and($figures->json('data.series.24'))->toMatchArray(['views' => 20, 'contacts' => 1])
        ->and($figures->json('data.ads_total'))->toBe(3)
        ->and(collect($figures->json('data.ads'))->pluck('title')->all())->toBe(['Toyota Axio 2017', 'Honda Fit 2014', 'Nissan Leaf 2016'])
        ->and($figures->json('data.ads.0.figures.views'))->toBe(60)
        ->and($figures->json('data.ads.0.seller'))->toMatchArray(['name' => 'Nimal Perera', 'you' => true])
        ->and($figures->json('data.ads.1.seller'))->toMatchArray(['name' => 'Kamal Silva', 'you' => false])
        // (60 + 12 + 8) views over the three ads of the category seen in these days.
        ->and($figures->json('data.ads.0.category_views'))->toBe(27)
        ->and($figures->json('data.ads.2.figures.views'))->toBe(0)
        ->and(collect($figures->json('data.quiet'))->pluck('title')->all())->toBe(['Honda Fit 2014'])
        ->and($figures->json('meta.whole_team'))->toBeTrue()
        ->and($figures->json('meta.periods'))->toBe([30, 7, 90])
        ->and($figures->json('meta.team'))->toHaveCount(2);

    // Seven days: the day five days ago is in, the period's start moves.
    $week = figuresOf($this->owner, '?days=7')->assertOk();
    expect($week->json('data.series'))->toHaveCount(7)
        ->and($week->json('data.totals.views'))->toBe(72);

    // One member's ads.
    $agentOnly = figuresOf($this->owner, '?member='.$this->agent->public_id)->assertOk();
    expect($agentOnly->json('data.totals.views'))->toBe(12)
        ->and(collect($agentOnly->json('data.ads'))->pluck('title')->all())->toBe(['Honda Fit 2014']);

    figuresOf($this->owner, '?days=5')->assertStatus(422);
});

it('gives an agent only their own ads, and nothing to a business not verified', function (): void {
    figuresDay($this->busy, 0, ['views' => 40]);
    figuresDay($this->quiet, 0, ['views' => 3, 'chats' => 1]);

    $agent = figuresOf($this->agent, '?member='.$this->owner->public_id)->assertOk();
    expect($agent->json('data.totals'))->toMatchArray(['views' => 3, 'contacts' => 1])
        ->and(collect($agent->json('data.ads'))->pluck('title')->all())->toBe(['Honda Fit 2014'])
        ->and($agent->json('data.quiet'))->toBe([])
        ->and($agent->json('meta.whole_team'))->toBeFalse()
        ->and($agent->json('meta.team'))->toBe([]);

    $this->business->update(['verification_status' => 'pending', 'verified_at' => null]);
    figuresOf($this->owner)->assertStatus(409)->assertJsonPath('error.code', 'business_not_verified');

    figuresOf(User::factory()->create())->assertNotFound();
});
