<?php

declare(strict_types=1);

use App\Modules\Billing\Actions\BillingPersonalData;
use App\Modules\Billing\Actions\PlaceOrder;
use App\Modules\Billing\Actions\RecordPayment;
use App\Modules\Billing\Actions\SyncProducts;
use App\Modules\Billing\Contracts\GatewayOutcome;
use App\Modules\Billing\Contracts\GatewayPayment;
use App\Modules\Billing\Contracts\OrderData;
use App\Modules\Billing\Contracts\OrderOffer;
use App\Modules\Billing\Contracts\Orders;
use App\Modules\Billing\Contracts\OrderStatus;
use App\Modules\Billing\Contracts\PriceBook;
use App\Modules\Billing\Contracts\ProductKind;
use App\Modules\Billing\Events\OrderPaid;
use App\Modules\Billing\Models\LedgerEntry;
use App\Modules\Billing\Models\ListingPromotion;
use App\Modules\Billing\Models\Order;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Models\Price;
use App\Modules\Billing\Models\Product;
use App\Modules\Catalogue\Contracts\Categories;
use App\Modules\Identity\Contracts\StaffRole;
use App\Modules\Identity\Models\User;
use App\Modules\Listings\Contracts\AdPlacement;
use App\Modules\Listings\Contracts\AdPlacements;
use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Listings\Models\Listing;
use App\Shared\Audit\AuditEntry;
use App\Shared\Http\ApiException;
use App\Shared\I18n\Locale;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

/** A price in force since yesterday, written straight to the table (as if published a month ago). */
function priceInForce(string $code, int $rupees, ?string $topCategory = null): Price
{
    return Price::query()->create([
        'product_id' => Product::query()->where('code', $code)->value('id'),
        'category_id' => $topCategory === null ? null : app(Categories::class)->posting($topCategory)?->categoryId,
        'amount_minor' => $rupees * 100,
        'currency' => 'LKR',
        'effective_from' => now()->subDay(),
    ]);
}

/** @param  array<string, mixed>  $state */
function boostableAd(array $state = []): Listing
{
    return Listing::factory()->create([
        'user_id' => User::factory()->create()->id, 'status' => ListingStatus::Live,
        'published_at' => now()->subDays(3), 'expires_at' => now()->addDays(57), ...$state,
    ]);
}

function grant(Listing $ad, string $product, ?int $staffId = null): OrderData
{
    return app(Orders::class)->grantBoost($ad->public_id, $product, $staffId ?? staffMember(StaffRole::Administrator)->id, 'Launch week: early sellers get a free boost');
}

function reported(Order $order, string $reference, int $amountMinor, bool $paid = true, string $currency = 'LKR'): GatewayPayment
{
    return new GatewayPayment($order->public_id, $reference, $paid ? GatewayOutcome::Paid : GatewayOutcome::Failed, $amountMinor, $currency, 'card', ['status_code' => $paid ? 2 : -2]);
}

it('seeds the products and plans of the configuration, once, with names in three languages', function (): void {
    expect(Product::query()->orderBy('position')->pluck('code')->all())->toBe(array_keys(config('billing.products')))
        ->and(app(PriceBook::class)->products(ProductKind::Boost))->toHaveCount(4);

    expect(app(SyncProducts::class)->run())->toBe(['products' => 0, 'plans' => 0]);

    app()->setLocale(Locale::Sinhala->value);
    expect(app(PriceBook::class)->product('top_7d')?->name)->toBe('ඉහළ දැන්වීම, දින 7');
    app()->setLocale(Locale::Tamil->value);
    expect(app(PriceBook::class)->product('plan_pro_12m')?->name)->toBe('Business Pro, 12 மாதங்கள்');

    config(['billing.products' => array_diff_key(config('billing.products'), ['featured_7d' => true])]);
    app(SyncProducts::class)->run();
    expect(Product::query()->where('code', 'featured_7d')->value('status'))->toBe(Product::RETIRED);
});

it('publishes a new or higher price 30 days ahead, and a lower one at once (BR9)', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-10 08:00', 'Asia/Colombo'));
    $book = app(PriceBook::class);
    $staff = staffMember(StaffRole::Administrator)->id;

    expect($book->earliestStart()->format('Y-m-d H:i'))->toBe('2027-01-10 00:00');

    expect(fn () => $book->schedule('bump', null, 150, CarbonImmutable::parse('2027-01-09', 'Asia/Colombo'), $staff, 'First price of the bump'))
        ->toThrow(ValidationException::class, 'the earliest start is 2027-01-10');
    $first = $book->schedule('bump', null, 150, CarbonImmutable::parse('2027-01-10', 'Asia/Colombo'), $staff, 'First price of the bump');
    expect($first->amountMinor)->toBe(15_000)
        ->and($first->current)->toBeFalse()
        ->and($first->effectiveFrom->setTimezone('Asia/Colombo')->format('Y-m-d H:i'))->toBe('2027-01-10 00:00');

    expect($book->priceFor('bump', null))->toBeNull()
        ->and($book->priceFor('bump', null, CarbonImmutable::parse('2027-01-10 01:00', 'Asia/Colombo'))?->amountMinor)->toBe(15_000);

    // Once it runs: a lower price may start today; a higher one needs the notice again.
    $this->travelTo(CarbonImmutable::parse('2027-01-15 08:00', 'Asia/Colombo'));
    $lower = $book->schedule('bump', null, 120, CarbonImmutable::parse('2027-01-15', 'Asia/Colombo'), $staff, 'A lower price for the season');
    expect($lower->current)->toBeTrue()
        ->and($book->priceFor('bump', null)?->amountMinor)->toBe(12_000);
    expect(fn () => $book->schedule('bump', null, 200, CarbonImmutable::parse('2027-02-01', 'Asia/Colombo'), $staff, 'A higher price, too soon'))
        ->toThrow(ValidationException::class);
    expect(fn () => $book->schedule('bump', null, 120, CarbonImmutable::parse('2027-03-01', 'Asia/Colombo'), $staff, 'The same price again'))
        ->toThrow(ValidationException::class, 'already the price');
    expect(fn () => $book->schedule('bump', null, 120, CarbonImmutable::parse('2027-01-14', 'Asia/Colombo'), $staff, 'Back in time'))
        ->toThrow(ValidationException::class, 'in the past');
    expect(fn () => $book->schedule('bump', null, 130, CarbonImmutable::parse('2027-01-15', 'Asia/Colombo'), $staff, 'short'))
        ->toThrow(ValidationException::class, 'at least 10 characters');

    $audit = AuditEntry::query()->where('action', 'billing.price.scheduled')->orderBy('id')->get();
    expect($audit)->toHaveCount(2)
        ->and($audit[1]->reason)->toBe('A lower price for the season')
        ->and($audit[1]->before)->toBe(['amount_minor' => 15_000]);
});

it('prices a top category apart, and falls back to the price for every ad', function (): void {
    priceInForce('top_7d', 600);
    priceInForce('top_7d', 1200, 'vehicles');
    $book = app(PriceBook::class);
    $cars = app(Categories::class)->posting('cars')?->categoryId;
    $phones = app(Categories::class)->posting('mobiles')?->categoryId;

    expect($phones)->not->toBeNull()
        ->and($book->priceFor('top_7d', $cars)?->amountMinor)->toBe(120_000)
        ->and($book->priceFor('top_7d', $phones)?->amountMinor)->toBe(60_000)
        ->and($book->product('top_7d')?->prices)->toHaveCount(2);

    $staff = staffMember(StaffRole::Administrator)->id;
    expect(fn () => $book->schedule('top_7d', $cars, 900, $book->earliestStart(), $staff, 'Cars are not a top category'))
        ->toThrow(ValidationException::class, 'top category');
});

it('cancels a price that has not started, never one that has, and never changes a price', function (): void {
    $book = app(PriceBook::class);
    $staff = staffMember(StaffRole::Administrator)->id;
    $later = $book->schedule('urgent_7d', null, 250, $book->earliestStart(), $staff, 'First price of Urgent');
    $running = priceInForce('bump', 150);

    expect($book->cancel($running->id, $staff, 'Trying to remove a price in force'))->toBeFalse()
        ->and($book->cancel($later->id, $staff, 'We decided to wait a month'))->toBeTrue()
        ->and(Price::query()->find($later->id))->toBeNull()
        ->and(AuditEntry::query()->where('action', 'billing.price.cancelled')->value('reason'))->toBe('We decided to wait a month');

    expect(fn () => $running->update(['amount_minor' => 1]))->toThrow(LogicException::class)
        ->and(fn () => $running->delete())->toThrow(LogicException::class);
});

it('lets staff give a live ad a bump free: an order at its price, all of it discounted, no money in the ledger', function (): void {
    Event::fake([OrderPaid::class]);
    priceInForce('bump', 150);
    $ad = boostableAd();
    $staff = staffMember(StaffRole::Administrator);

    $order = grant($ad, 'bump', $staff->id);

    expect($order->status)->toBe(OrderStatus::Paid)
        ->and($order->offer)->toBe(OrderOffer::StaffGrant)
        ->and([$order->subtotalMinor, $order->discountMinor, $order->totalMinor])->toBe([15_000, 15_000, 0])
        ->and($order->memberId)->toBe($ad->user_id)
        ->and($order->grantedBy)->toBe($staff->id)
        ->and($ad->refresh()->bumped_at)->not->toBeNull()
        ->and(LedgerEntry::query()->count())->toBe(0)
        ->and(ListingPromotion::query()->sole()->status)->toBe(ListingPromotion::ENDED);
    Event::assertDispatched(OrderPaid::class, fn (OrderPaid $e): bool => $e->publicId === $order->publicId && $e->totalMinor === 0);

    $audit = AuditEntry::query()->where('action', 'billing.order.granted')->sole();
    expect($audit->reason)->toBe('Launch week: early sellers get a free boost')
        ->and($audit->after['listing'])->toBe($ad->public_id);

    // Only a live ad, a boost, and with a reason.
    $paused = boostableAd(['status' => ListingStatus::Paused]);
    expect(fn () => grant($paused, 'bump'))->toThrow(ValidationException::class, 'live on the site')
        ->and(fn () => grant($ad, 'plan_pro_1m'))->toThrow(ValidationException::class)
        ->and(fn () => app(Orders::class)->grantBoost($ad->public_id, 'bump', $staff->id, 'free'))->toThrow(ValidationException::class);
});

it('keeps at most two Top ads per category and district: the third starts when one ends', function (): void {
    $colombo = 1;
    $first = grant(boostableAd(['district_id' => $colombo]), 'top_7d');
    $this->travel(2)->days();
    grant(boostableAd(['district_id' => $colombo]), 'top_7d');
    grant(boostableAd(['district_id' => $colombo + 1]), 'top_7d'); // another district: its own slots
    $waiting = boostableAd(['district_id' => $colombo]);
    $third = grant($waiting, 'top_7d');

    expect($third->items[0]->startsAt?->equalTo($first->items[0]->endsAt))->toBeTrue()
        ->and($third->items[0]->endsAt?->equalTo($first->items[0]->endsAt?->addDays(7)))->toBeTrue()
        ->and(ListingPromotion::query()->where('listing_id', $waiting->id)->value('status'))->toBe(ListingPromotion::SCHEDULED)
        ->and($waiting->refresh()->top_until)->toBeNull();

    $this->travelTo($first->items[0]->endsAt->addMinute());
    $this->artisan('billing:promotions')->assertSuccessful();

    expect(ListingPromotion::query()->where('listing_id', $waiting->id)->value('status'))->toBe(ListingPromotion::ACTIVE)
        ->and($waiting->refresh()->top_until?->equalTo($third->items[0]->endsAt))->toBeTrue()
        ->and(ListingPromotion::query()->where('order_item_id', Order::query()->where('public_id', $first->publicId)->sole()->items()->value('id'))->value('status'))->toBe(ListingPromotion::ENDED);
});

it('adds a second boost of the same kind after the first instead of overlapping it', function (): void {
    $ad = boostableAd();
    $one = grant($ad, 'urgent_7d');
    $two = grant($ad, 'urgent_7d');

    expect($two->items[0]->startsAt?->equalTo($one->items[0]->endsAt))->toBeTrue()
        ->and($ad->refresh()->urgent_until?->equalTo($one->items[0]->endsAt))->toBeTrue();

    $placements = app(AdPlacements::class);
    expect($placements->find($ad->public_id)?->until(AdPlacement::Urgent, CarbonImmutable::now()))->not->toBeNull();
});

it('pays an order once from a verified gateway report, and balances the ledger', function (): void {
    Event::fake([OrderPaid::class]);
    priceInForce('top_7d', 600);
    $ad = boostableAd();
    $placements = app(AdPlacements::class);
    $order = app(PlaceOrder::class)->boost($ad->user_id, $placements->find($ad->public_id), 'top_7d', 'checkout-1');

    expect($order->status)->toBe(OrderStatus::Pending)
        ->and($order->total_minor)->toBe(60_000)
        ->and(app(PlaceOrder::class)->boost($ad->user_id, $placements->find($ad->public_id), 'top_7d', 'checkout-1')->id)->toBe($order->id)
        ->and($ad->refresh()->top_until)->toBeNull();

    $record = app(RecordPayment::class);
    $record->record('test', reported($order, 'PAY-1', 60_000, paid: false));
    expect($order->refresh()->status)->toBe(OrderStatus::Pending);

    $record->record('test', reported($order, 'PAY-2', 60_000));
    $record->record('test', reported($order, 'PAY-2', 60_000)); // the gateway repeats itself

    expect($order->refresh()->status)->toBe(OrderStatus::Paid)
        ->and(Payment::query()->where('order_id', $order->id)->pluck('status')->all())->toBe([Payment::FAILED, Payment::CONFIRMED])
        ->and($ad->refresh()->top_until)->not->toBeNull();
    Event::assertDispatchedTimes(OrderPaid::class, 1);

    $entries = LedgerEntry::query()->where('order_id', $order->id)->get();
    expect($entries->where('direction', LedgerEntry::DEBIT)->sum('amount_minor'))->toBe(60_000)
        ->and($entries->where('direction', LedgerEntry::CREDIT)->sum('amount_minor'))->toBe(60_000);

    expect(fn () => $entries->first()?->update(['amount_minor' => 1]))->toThrow(LogicException::class)
        ->and(fn () => LedgerEntry::query()->where('order_id', $order->id)->delete())->toThrow(LogicException::class);
});

it('delivers nothing for a payment of another amount, and keeps a second payment for a refund', function (): void {
    priceInForce('urgent_7d', 250);
    $ad = boostableAd();
    $place = fn (string $key): Order => app(PlaceOrder::class)->boost($ad->user_id, app(AdPlacements::class)->find($ad->public_id), 'urgent_7d', $key);
    $record = app(RecordPayment::class);

    $short = $place('a');
    $record->record('test', reported($short, 'P-1', 100));
    expect($short->refresh()->status)->toBe(OrderStatus::Pending)
        ->and(Payment::query()->where('gateway_reference', 'P-1')->value('status'))->toBe(Payment::MISMATCH)
        ->and($ad->refresh()->urgent_until)->toBeNull()
        ->and(LedgerEntry::query()->count())->toBe(0);

    $twice = $place('b');
    $record->record('test', reported($twice, 'P-2', 25_000));
    $record->record('test', reported($twice, 'P-3', 25_000));
    expect(LedgerEntry::query()->where('order_id', $twice->id)->where('direction', LedgerEntry::DEBIT)->sum('amount_minor'))->toBe(50_000)
        ->and(ListingPromotion::query()->where('listing_id', $ad->id)->count())->toBe(1);

    expect($record->record('test', new GatewayPayment('01JUNKNOWNORDER0000000000', 'P-4', GatewayOutcome::Paid, 1, 'LKR', null, [])))->toBeNull();
});

it('refuses to sell what has no price, and an idempotency key of another member', function (): void {
    $ad = boostableAd();
    $promotable = app(AdPlacements::class)->find($ad->public_id);

    expect(fn () => app(PlaceOrder::class)->boost($ad->user_id, $promotable, 'bump', 'k'))->toThrow(ApiException::class);

    priceInForce('bump', 150);
    app(PlaceOrder::class)->boost($ad->user_id, $promotable, 'bump', 'k');
    expect(fn () => app(PlaceOrder::class)->boost(User::factory()->create()->id, $promotable, 'bump', 'k'))->toThrow(ApiException::class);
});

it("gives a member's orders in their copy of their data, and keeps them as accounting records", function (): void {
    $ad = boostableAd();
    grant($ad, 'bump');

    $copy = app(BillingPersonalData::class)->export($ad->user_id);
    expect($copy['orders'])->toHaveCount(1)
        ->and($copy['orders'][0]['items'][0]['product'])->toBe('bump')
        ->and(app(BillingPersonalData::class)->erase($ad->user_id))->toBe(0)
        ->and(Order::query()->where('user_id', $ad->user_id)->count())->toBe(1);
});
