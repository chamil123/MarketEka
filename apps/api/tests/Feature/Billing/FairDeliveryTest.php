<?php

declare(strict_types=1);

use App\Modules\Billing\Actions\FairDelivery;
use App\Modules\Billing\Actions\PlaceOrder;
use App\Modules\Billing\Actions\RecordPayment;
use App\Modules\Billing\Contracts\GatewayOutcome;
use App\Modules\Billing\Contracts\GatewayPayment;
use App\Modules\Billing\Contracts\Orders;
use App\Modules\Billing\Contracts\OrderStatus;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\ListingPromotion;
use App\Modules\Billing\Models\Order;
use App\Modules\Billing\Models\Outage;
use App\Modules\Billing\Models\Price;
use App\Modules\Billing\Models\Product;
use App\Modules\Billing\Models\Refund;
use App\Modules\Identity\Contracts\StaffRole;
use App\Modules\Identity\Models\User;
use App\Modules\Listings\Contracts\AdPlacements;
use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Listings\Models\Listing;
use App\Modules\Notifications\Models\MemberNotification;
use App\Shared\Audit\AuditEntry;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Page;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    config([
        'features.member_checkout.default' => true,
        'billing.gateway' => 'payhere',
        'billing.payhere' => ['merchant_id' => '1211149', 'merchant_secret' => 'sandbox-secret-for-tests', 'app_id' => 'app', 'app_secret' => 'app-secret', 'sandbox' => true, 'notify_url' => null],
        'billing.fair_delivery' => ['wait_days' => 30, 'outage_minutes' => 60, 'outage_max_age_days' => 30],
    ]);
    Http::fake([
        'sandbox.payhere.lk/merchant/v1/oauth/token' => Http::response(['access_token' => 'token-1', 'token_type' => 'bearer', 'expires_in' => 599]),
        'sandbox.payhere.lk/merchant/v1/payment/refund' => Http::response(['status' => 1, 'msg' => 'Refund successfully processed', 'data' => 'R-9001']),
    ]);
    $this->freezeSecond(); // the database keeps whole seconds
});

/** @param  array<string, mixed>  $state */
function fairAd(array $state = []): Listing
{
    return Listing::factory()->create([
        'user_id' => User::factory()->create()->id, 'status' => ListingStatus::Live,
        'published_at' => now()->subDays(3), 'expires_at' => now()->addDays(57), ...$state,
    ]);
}

/** An order for a boost, placed while the ad is live, then `$before` (the ad changing), then paid through PayHere. */
function fairPaid(Listing $ad, string $product, int $rupees, ?Closure $before = null): Order
{
    Price::query()->firstOrCreate(
        ['product_id' => Product::query()->where('code', $product)->value('id'), 'category_id' => null],
        ['amount_minor' => $rupees * 100, 'currency' => 'LKR', 'effective_from' => now()->subDay()],
    );
    $order = app(PlaceOrder::class)->boost($ad->user_id, app(AdPlacements::class)->find($ad->public_id), $product, 'fair-'.$ad->id.'-'.$product);
    if ($before !== null) {
        $before();
    }
    app(RecordPayment::class)->record('payhere', new GatewayPayment($order->public_id, 'PH-'.$order->id, GatewayOutcome::Paid, $rupees * 100, 'LKR', 'VISA', ['status_code' => 2]));

    return $order->refresh();
}

function promotionOf(Order $order): ListingPromotion
{
    return ListingPromotion::query()->where('order_item_id', $order->items()->value('id'))->sole();
}

function runPromotions(): void
{
    test()->artisan('billing:promotions')->assertSuccessful();
}

it('keeps a paid boost waiting while its ad is paused, and runs all its time once the ad is live again', function (): void {
    $ad = fairAd();
    $order = fairPaid($ad, 'urgent_7d', 700, fn () => $ad->update(['status' => ListingStatus::Paused]));

    expect($order->status)->toBe(OrderStatus::Paid)
        ->and(promotionOf($order)->status)->toBe(ListingPromotion::WAITING)
        ->and(promotionOf($order)->remaining_minutes)->toBe(7 * 1440)
        ->and($ad->refresh()->urgent_until)->toBeNull();

    $this->travel(3)->days();
    $ad->update(['status' => ListingStatus::Live]);
    runPromotions();

    $promotion = promotionOf($order);
    expect($promotion->status)->toBe(ListingPromotion::ACTIVE)
        ->and($promotion->ends_at->equalTo(now()->addDays(7)))->toBeTrue()
        ->and($ad->refresh()->urgent_until?->equalTo(now()->addDays(7)))->toBeTrue()
        ->and($order->items()->sole()->ends_at?->equalTo(now()->addDays(7)))->toBeTrue()
        ->and(Refund::query()->count())->toBe(0)
        ->and(MemberNotification::query()->where('user_id', $ad->user_id)->where('type', 'boost_rerun')->exists())->toBeTrue();
});

it('makes a running boost wait when its ad goes away, and gives back the share it did not run after 30 days', function (): void {
    actAs('+94771234567');
    $ad = fairAd(['user_id' => User::query()->whereHas('phones', fn ($q) => $q->where('e164', '+94771234567'))->value('id')]);
    $order = fairPaid($ad, 'urgent_7d', 700);
    expect(promotionOf($order)->status)->toBe(ListingPromotion::ACTIVE);

    $this->travel(2)->days();
    $ad->update(['status' => ListingStatus::Paused]);
    runPromotions();
    expect(promotionOf($order)->status)->toBe(ListingPromotion::WAITING)
        ->and(promotionOf($order)->remaining_minutes)->toBe(5 * 1440)
        ->and($ad->refresh()->urgent_until)->toBeNull();
    $this->withHeaders(fromWebsite())->getJson("/api/v1/me/orders/{$order->public_id}")->assertOk()
        ->assertJsonPath('data.items.0.state', 'waiting')
        ->assertJsonPath('data.items.0.refund_on', now()->addDays(30)->toIso8601ZuluString());

    $this->travel(29)->days();
    runPromotions();
    expect(Refund::query()->count())->toBe(0);

    $this->travel(1)->days();
    runPromotions();

    // 5 of 7 days not run: Rs. 500 of Rs. 700, by the gateway, asked for by no one.
    $refund = Refund::query()->sole();
    expect($refund->amount_minor)->toBe(50_000)
        ->and($refund->status)->toBe(Refund::REFUNDED)
        ->and($refund->cause)->toBe(Refund::NOT_DELIVERED)
        ->and($refund->requested_by)->toBeNull()
        ->and(promotionOf($order)->status)->toBe(ListingPromotion::REFUNDED)
        ->and($order->refresh()->status)->toBe(OrderStatus::Paid)
        ->and(Invoice::query()->where('kind', Invoice::CREDIT_NOTE)->where('refund_id', $refund->id)->exists())->toBeTrue()
        ->and(AuditEntry::query()->where('action', 'billing.refund.not_delivered')->where('actor_type', 'system')->exists())->toBeTrue()
        ->and(MemberNotification::query()->where('user_id', $ad->user_id)->where('type', 'boost_refunded')->exists())->toBeTrue();
    Http::assertSent(fn ($request) => str_contains($request->url(), 'payment/refund') && $request['amount'] === '500.00');

    runPromotions();
    expect(Refund::query()->count())->toBe(1);

    actAs('+94771234567');
    $this->withHeaders(fromWebsite())->getJson("/api/v1/me/orders/{$order->public_id}")->assertOk()
        ->assertJsonPath('data.status', 'paid')
        ->assertJsonPath('data.items.0.state', 'refunded')
        ->assertJsonPath('data.items.0.refund_on', null)
        ->assertJsonPath('data.refunded_minor', 50_000)
        ->assertJsonCount(1, 'data.credit_notes');
});

it('gives back in full a boost paid for after its ad was sold, and ends one whose ad is sold while it runs', function (): void {
    $sold = fairAd();
    $order = fairPaid($sold, 'urgent_7d', 700, fn () => $sold->update(['status' => ListingStatus::Sold]));

    $refund = Refund::query()->sole();
    expect($refund->amount_minor)->toBe(70_000)
        ->and($refund->status)->toBe(Refund::REFUNDED)
        ->and($order->refresh()->status)->toBe(OrderStatus::Refunded)
        ->and(ListingPromotion::query()->where('listing_id', $sold->id)->exists())->toBeFalse();
    // The whole payment: PayHere is sent no amount.
    Http::assertSent(fn ($request) => str_contains($request->url(), 'payment/refund') && ! isset($request['amount']));

    $running = fairAd();
    $paid = fairPaid($running, 'urgent_7d', 700);
    $this->travel(1)->days();
    $running->update(['status' => ListingStatus::Sold]);
    runPromotions();

    expect(promotionOf($paid)->status)->toBe(ListingPromotion::ENDED)
        ->and(Refund::query()->count())->toBe(1);
});

it('gives a free boost back when its ad was gone before it ever ran, and nothing for a staff grant', function (): void {
    $ad = fairAd();
    $staff = staffMember(StaffRole::Administrator);
    $granted = app(Orders::class)->grantBoost($ad->public_id, 'urgent_7d', $staff->id, 'Launch week: early sellers get a free boost');
    $order = Order::query()->where('public_id', $granted->publicId)->sole();

    $this->travel(1)->days();
    $ad->update(['status' => ListingStatus::Paused]);
    runPromotions();
    $this->travel(31)->days();
    runPromotions();

    expect(promotionOf($order)->status)->toBe(ListingPromotion::ENDED)
        ->and(Refund::query()->count())->toBe(0)
        ->and(MemberNotification::query()->where('type', 'boost_refunded')->exists())->toBeFalse();
});

it('gives the boosts that ran through an outage its time again, and does the bumps done in it again', function (): void {
    $staff = staffMember(StaffRole::Administrator);
    $running = fairAd();
    $boost = fairPaid($running, 'urgent_7d', 700);
    $endsAt = promotionOf($boost)->ends_at;

    $this->travel(1)->days();
    $bumped = fairAd();
    fairPaid($bumped, 'bump', 300);
    $start = CarbonImmutable::now()->subMinutes(30);
    $this->travel(3)->hours();
    $bumped->update(['bumped_at' => now()->subDays(2)]);

    $outage = app(FairDelivery::class)->outage('site', $start, $start->addHours(2), $staff->id, 'The server was down: uptime alert at 10:05');

    expect($outage->boosts_extended)->toBe(1)
        ->and($outage->bumps_repeated)->toBe(1)
        ->and(promotionOf($boost)->ends_at->equalTo($endsAt->addHours(2)))->toBeTrue()
        ->and(promotionOf($boost)->extended_minutes)->toBe(120)
        ->and($running->refresh()->urgent_until?->equalTo($endsAt->addHours(2)))->toBeTrue()
        ->and($bumped->refresh()->bumped_at?->equalTo(now()))->toBeTrue()
        ->and(AuditEntry::query()->where('action', 'billing.outage.recorded')->where('reason', 'The server was down: uptime alert at 10:05')->exists())->toBeTrue()
        ->and(MemberNotification::query()->where('user_id', $running->user_id)->where('type', 'boost_rerun')->exists())->toBeTrue();

    // No time is given twice, and an outage is in the past and recent.
    $error = fn (Closure $call): array => (function () use ($call): array {
        try {
            $call();
        } catch (ValidationException $e) {
            return array_keys($e->errors());
        }

        return [];
    })();
    expect($error(fn () => app(FairDelivery::class)->outage('site', $start->addHour(), $start->addHours(3), $staff->id, 'The same outage, recorded twice')))->toBe(['starts_at'])
        ->and($error(fn () => app(FairDelivery::class)->outage('search', CarbonImmutable::now()->subHour(), CarbonImmutable::now()->addHour(), $staff->id, 'Search is down right now')))->toBe(['ends_at'])
        ->and($error(fn () => app(FairDelivery::class)->outage('search', CarbonImmutable::now()->subDays(40), CarbonImmutable::now()->subDays(39), $staff->id, 'An old outage, found late')))->toBe(['ends_at'])
        ->and($error(fn () => app(FairDelivery::class)->outage('email', CarbonImmutable::now()->subHours(5), CarbonImmutable::now()->subHours(4), $staff->id, 'The email provider was down')))->toBe(['what'])
        ->and(Outage::query()->count())->toBe(1);
});

it('lets staff see outages and only those who give boosts record one, in Sri Lanka time', function (): void {
    signInAsStaff(staffMember(StaffRole::Support));
    $this->get('/staff/billing/outages')->assertOk()->assertInertia(fn (Page $page) => $page->component('billing/Outages')->where('record_url', null)->where('minutes', 60));
    $this->post('/staff/billing/outages', ['what' => 'site', 'starts_at' => '2026-01-01T10:00', 'ends_at' => '2026-01-01T12:00', 'reason' => 'Down for two hours'])->assertForbidden();

    signInAsStaff(staffMember(StaffRole::Administrator));
    $from = CarbonImmutable::now('Asia/Colombo')->subHours(5)->startOfMinute();
    $this->post('/staff/billing/outages', [
        'what' => 'search', 'starts_at' => $from->format('Y-m-d\TH:i'), 'ends_at' => $from->addHours(2)->format('Y-m-d\TH:i'), 'reason' => 'Meilisearch was down: the host restarted it',
    ])->assertRedirect('/staff/billing/outages');

    $outage = Outage::query()->sole();
    expect($outage->what)->toBe('search')
        ->and($outage->starts_at->equalTo($from->utc()))->toBeTrue()
        ->and($outage->recorded_by)->not->toBeNull();
    $this->get('/staff/billing/outages')->assertOk()->assertInertia(fn (Page $page) => $page->component('billing/Outages')
        ->where('outages.rows.0.what', 'search')
        ->where('record_url', '/staff/billing/outages'));
});

it('refunds a payment in parts, with a credit note each, and the order is refunded only when all of it is back', function (): void {
    $ad = fairAd();
    $order = fairPaid($ad, 'urgent_7d', 700);
    $payment = $order->payments()->sole();
    $support = staffMember(StaffRole::Support);
    $admin = staffMember(StaffRole::Administrator);

    signInAsStaff($support);
    $this->get('/staff/billing/orders')->assertOk()->assertInertia(fn (Page $page) => $page->where('orders.rows.0.payments.0.left', 700));
    $this->post("/staff/billing/orders/{$order->public_id}/refund", ['payment' => $payment->id, 'amount' => 800, 'reason' => 'Two days lost to a bug, says the member']);
    expect(staffErrorsOn('/staff/billing/orders'))->toHaveKey('amount');
    $this->post("/staff/billing/orders/{$order->public_id}/refund", ['payment' => $payment->id, 'amount' => 200, 'reason' => 'Two days lost to a bug, says the member'])
        ->assertRedirect('/staff/billing/refunds');

    signInAsStaff($admin);
    $first = Refund::query()->sole();
    $this->post("/staff/billing/refunds/{$first->public_id}/approve", ['reason' => 'Checked: two days lost'])->assertRedirect('/staff/billing/refunds');
    expect($first->refresh()->status)->toBe(Refund::REFUNDED)
        ->and($first->amount_minor)->toBe(20_000)
        ->and($order->refresh()->status)->toBe(OrderStatus::Paid);
    Http::assertSent(fn ($request) => str_contains($request->url(), 'payment/refund') && $request['amount'] === '200.00');

    signInAsStaff($support);
    $this->get('/staff/billing/orders')->assertOk()->assertInertia(fn (Page $page) => $page->where('orders.rows.0.payments.0.left', 500));
    $this->post("/staff/billing/orders/{$order->public_id}/refund", ['payment' => $payment->id, 'reason' => 'The member asks for the rest back'])->assertRedirect('/staff/billing/refunds');
    signInAsStaff($admin);
    $second = Refund::query()->where('id', '!=', $first->id)->sole();
    $this->post("/staff/billing/refunds/{$second->public_id}/approve", ['reason' => 'Agreed: the rest goes back'])->assertRedirect('/staff/billing/refunds');

    $notes = Invoice::query()->where('kind', Invoice::CREDIT_NOTE)->orderBy('id')->get();
    expect($second->refresh()->amount_minor)->toBe(50_000)
        ->and($order->refresh()->status)->toBe(OrderStatus::Refunded)
        ->and($notes)->toHaveCount(2)
        ->and($notes->pluck('refund_id')->all())->toBe([$first->id, $second->id])
        ->and($notes->first()?->lines[0]['amount_minor'])->toBe(20_000);
});
