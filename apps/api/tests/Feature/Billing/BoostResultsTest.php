<?php

declare(strict_types=1);

use App\Modules\Billing\Actions\PlaceOrder;
use App\Modules\Billing\Actions\RecordPayment;
use App\Modules\Billing\Contracts\GatewayOutcome;
use App\Modules\Billing\Contracts\GatewayPayment;
use App\Modules\Billing\Models\ListingPromotion;
use App\Modules\Billing\Models\Price;
use App\Modules\Billing\Models\Product;
use App\Modules\Identity\Models\User;
use App\Modules\Listings\Contracts\AdPlacements;
use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Listings\Models\Listing;
use App\Modules\Listings\Models\ListingDailyStat;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;

/*
 * What a boost did (K-5-08, BIZ-04; 04 "proof of delivery for every rupee"): the ad's figures on
 * the days it ran, and on as many days just before, for its seller only.
 */

uses(RefreshDatabase::class);

beforeEach(function (): void {
    config([
        'features.member_checkout.default' => true,
        'billing.gateway' => 'payhere',
        'billing.payhere' => ['merchant_id' => '1211149', 'merchant_secret' => 'sandbox-secret-for-tests', 'app_id' => 'app', 'app_secret' => 'app-secret', 'sandbox' => true, 'notify_url' => null],
    ]);
    $this->freezeSecond();
});

function resultsDay(Listing $ad, string $date, int $views, int $chats = 0): void
{
    ListingDailyStat::query()->create(['listing_id' => $ad->id, 'date' => $date, 'views' => $views, 'reveals' => 0, 'whatsapp_clicks' => 0, 'chats' => $chats, 'favourites' => 0]);
}

it('shows the seller each boost\'s figures beside as many days before it began', function (): void {
    $seller = User::factory()->create();
    $ad = Listing::factory()->create(['user_id' => $seller->id, 'status' => ListingStatus::Live, 'published_at' => now()->subDays(20), 'expires_at' => now()->addDays(40)]);
    Price::query()->firstOrCreate(
        ['product_id' => Product::query()->where('code', 'urgent_7d')->value('id'), 'category_id' => null],
        ['amount_minor' => 70_000, 'currency' => 'LKR', 'effective_from' => now()->subDay()],
    );
    $order = app(PlaceOrder::class)->boost($seller->id, app(AdPlacements::class)->find($ad->public_id), 'urgent_7d', 'results-'.$ad->id);
    app(RecordPayment::class)->record('payhere', new GatewayPayment($order->public_id, 'PH-'.$order->id, GatewayOutcome::Paid, 70_000, 'LKR', 'VISA', ['status_code' => 2]));
    $promotion = ListingPromotion::query()->where('listing_id', $ad->id)->sole();

    $start = CarbonImmutable::parse($promotion->starts_at)->setTimezone('Asia/Colombo')->startOfDay();
    // Three days of the boost have passed, today included.
    $this->travelTo($start->addDays(2)->setTime(12, 0));
    resultsDay($ad, $start->subDays(3)->toDateString(), 5);
    resultsDay($ad, $start->subDays(1)->toDateString(), 7, 1);
    resultsDay($ad, $start->subDays(4)->toDateString(), 100); // before the days compared
    resultsDay($ad, $start->toDateString(), 30, 2);
    resultsDay($ad, $start->addDays(2)->toDateString(), 20, 1);

    $this->actingAs($seller);
    $results = $this->withHeaders(fromWebsite())->getJson("/api/v1/me/ads/{$ad->public_id}/boost-results")->assertOk();

    expect($results->json('data'))->toHaveCount(1)
        ->and($results->json('data.0'))->toMatchArray(['product' => 'urgent_7d', 'placement' => 'urgent', 'running' => true, 'days' => 3])
        ->and($results->json('data.0.name'))->not->toBe('')
        ->and($results->json('data.0.during'))->toMatchArray(['views' => 50, 'chats' => 3, 'contacts' => 3])
        ->and($results->json('data.0.before'))->toMatchArray(['views' => 12, 'contacts' => 1]);

    // Shown whatever the checkout switch says; never to another member.
    config(['features.member_checkout.default' => false]);
    $this->getJson("/api/v1/me/ads/{$ad->public_id}/boost-results")->assertOk()->assertJsonCount(1, 'data');
    app('auth')->forgetGuards();
    $this->actingAs(User::factory()->create());
    $this->getJson("/api/v1/me/ads/{$ad->public_id}/boost-results")->assertNotFound();
});

it('answers an empty list for an ad never boosted', function (): void {
    $seller = User::factory()->create();
    $ad = Listing::factory()->create(['user_id' => $seller->id, 'status' => ListingStatus::Live, 'published_at' => now()->subDays(2), 'expires_at' => now()->addDays(40)]);
    $this->actingAs($seller);
    $this->withHeaders(fromWebsite())->getJson("/api/v1/me/ads/{$ad->public_id}/boost-results")->assertOk()->assertExactJson(['data' => []]);
});
