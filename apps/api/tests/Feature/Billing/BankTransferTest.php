<?php

declare(strict_types=1);

use App\Modules\Billing\Actions\ExpireOrders;
use App\Modules\Billing\Contracts\BusinessPlans;
use App\Modules\Billing\Contracts\OrderStatus;
use App\Modules\Billing\Contracts\Refunds;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\LedgerEntry;
use App\Modules\Billing\Models\Order;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Models\Price;
use App\Modules\Billing\Models\Product;
use App\Modules\Billing\Models\Refund;
use App\Modules\Business\Contracts\BusinessType;
use App\Modules\Business\Models\Business;
use App\Modules\Catalogue\Contracts\Markets;
use App\Modules\Identity\Contracts\StaffRole;
use App\Modules\Identity\Contracts\VerificationStatus;
use App\Modules\Identity\Events\BusinessVerificationChanged;
use App\Modules\Identity\Models\User;
use App\Shared\Audit\AuditEntry;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Page;

/*
 * A business plan paid by bank transfer (K-6-13, PAY-03): the member places the order and is shown
 * Marketeka's account and the order's reference; an administrator records the transfer from the
 * bank statement; from there it is a payment like any other (the ledger, the invoice, the plan).
 * Only Marketeka's own products, only to Marketeka's own account (BR14).
 */

uses(RefreshDatabase::class);

beforeEach(function (): void {
    config([
        'features.business_accounts.default' => true,
        'features.member_checkout.default' => true,
        'features.bank_transfer.default' => true,
        'billing.bank_transfer.bank' => 'Test Bank',
        'billing.bank_transfer.branch' => 'Colombo 03',
        'billing.bank_transfer.account_name' => 'Marketeka (Pvt) Ltd',
        'billing.bank_transfer.account_number' => '001234567890',
    ]);
    Price::query()->create(['product_id' => Product::query()->where('code', 'plan_plus_1m')->value('id'), 'amount_minor' => 450_000, 'currency' => 'LKR', 'effective_from' => now()->subDay()]);
});

/** The signed-in member (+94771234567) with a verified business. */
function bankBusiness(): Business
{
    signInMemberByCode()->assertOk();
    $owner = User::query()->whereHas('phones', fn ($q) => $q->where('e164', '+94771234567'))->sole();
    $business = Business::query()->create([
        'market_id' => app(Markets::class)->default()->id,
        'owner_user_id' => $owner->id,
        'name' => 'Lanka Motors',
        'slug' => 'lanka-motors',
        'type' => BusinessType::SoleProprietorship,
        'registration_no' => 'WCO/'.Str::upper(Str::random(6)),
        'verification_status' => 'pending',
        'status' => 'active',
    ]);
    event(new BusinessVerificationChanged($owner->id, $business->id, (string) Str::ulid(), VerificationStatus::Approved, $business->name));

    return $business->refresh();
}

/**
 * The orders placed for a bank transfer: a newly verified business also has its launch offer's order.
 *
 * @return Builder<Order>
 */
function bankOrders(): Builder
{
    return Order::query()->whereNotNull('pay_reference');
}

/**
 * The form is refused with an error on this field (the staff session keeps it for the next page).
 *
 * @param  array<string, mixed>  $data
 */
function refusedTransfer(string $url, array $data, string $field): void
{
    test()->post($url, $data)->assertRedirect();
    test()->get('/staff/billing/orders')->assertInertia(fn (Page $page) => $page->has("errors.{$field}"));
}

/** @param  array<string, mixed>  $extra */
function orderPlanByBank(array $extra = []): TestResponse
{
    return test()->withHeaders(fromWebsite())->postJson('/api/v1/me/plan/orders', ['product' => 'plan_plus_1m', 'key' => Str::random(24), 'pay_by' => 'bank_transfer', ...$extra]);
}

it('places a plan order to be paid by bank transfer: our account, a reference, no gateway needed', function (): void {
    $this->freezeSecond();
    bankBusiness();

    $this->withHeaders(fromWebsite())->getJson('/api/v1/me/plan/offer')->assertOk()
        ->assertJsonPath('data.payments_open', false)
        ->assertJsonPath('data.bank_transfer', true);

    $placed = orderPlanByBank()->assertCreated()
        ->assertJsonPath('data.checkout', null)
        ->assertJsonPath('data.order.status', 'pending')
        ->assertJsonPath('data.order.can_pay', false)
        ->assertJsonPath('data.order.bank_transfer.bank', 'Test Bank')
        ->assertJsonPath('data.order.bank_transfer.branch', 'Colombo 03')
        ->assertJsonPath('data.order.bank_transfer.account_name', 'Marketeka (Pvt) Ltd')
        ->assertJsonPath('data.order.bank_transfer.account_number', '001234567890')
        ->assertJsonPath('data.order.bank_transfer.amount_minor', 450_000)
        ->assertJsonPath('data.order.bank_transfer.pay_until', now()->addDays(7)->toIso8601ZuluString())
        ->assertJsonPath('data.order.bank_transfer.confirm_days', 2);
    $reference = (string) $placed->json('data.order.bank_transfer.reference');

    $order = bankOrders()->sole();
    expect($reference)->toMatch('/^MK[2-9A-HJ-NP-Z]{8}$/')
        ->and($order->pay_by)->toBe('bank_transfer')
        ->and($order->pay_reference)->toBe($reference)
        // Nothing is paid, delivered or written to the ledger until the money is seen.
        ->and(Payment::query()->count())->toBe(0)
        ->and(LedgerEntry::query()->count())->toBe(0);

    // The order page shows the same while it waits.
    $this->withHeaders(fromWebsite())->getJson("/api/v1/me/orders/{$order->public_id}")->assertOk()
        ->assertJsonPath('data.bank_transfer.reference', $reference);
});

it('offers no bank transfer while its switch is off or the account is not filled in', function (): void {
    bankBusiness();

    config(['features.bank_transfer.default' => false]);
    $this->withHeaders(fromWebsite())->getJson('/api/v1/me/plan/offer')->assertOk()->assertJsonPath('data.bank_transfer', false);
    orderPlanByBank()->assertConflict()->assertJsonPath('error.code', 'bank_transfer_closed');

    config(['features.bank_transfer.default' => true, 'billing.bank_transfer.account_number' => '']);
    $this->withHeaders(fromWebsite())->getJson('/api/v1/me/plan/offer')->assertOk()->assertJsonPath('data.bank_transfer', false);
    orderPlanByBank()->assertConflict()->assertJsonPath('error.code', 'bank_transfer_closed');

    // Another way to pay is not made up either.
    orderPlanByBank(['pay_by' => 'cash'])->assertUnprocessable();
    expect(bankOrders()->count())->toBe(0);
});

it('keeps a bank transfer order waiting for days, not minutes, then closes it', function (): void {
    bankBusiness();
    orderPlanByBank()->assertCreated();
    $order = bankOrders()->sole();

    expect(app(ExpireOrders::class)->run(CarbonImmutable::now()->addDays(6)))->toBe(0)
        ->and($order->refresh()->status)->toBe(OrderStatus::Pending)
        ->and(app(ExpireOrders::class)->run(CarbonImmutable::now()->addDays(7)->addMinute()))->toBe(1)
        ->and($order->refresh()->status)->toBe(OrderStatus::Cancelled);

    // Closed: the member is no longer told to send money.
    $this->withHeaders(fromWebsite())->getJson("/api/v1/me/orders/{$order->public_id}")->assertOk()->assertJsonPath('data.bank_transfer', null);
});

it('lets an administrator record the transfer: the order is paid, the plan runs, an invoice is issued, audited', function (): void {
    $business = bankBusiness();
    orderPlanByBank()->assertCreated();
    $order = bankOrders()->sole();
    $before = app(BusinessPlans::class)->current($business->id)->runEnd;
    $today = CarbonImmutable::now('Asia/Colombo')->format('Y-m-d');

    $admin = signInAsStaff(staffMember(StaffRole::Administrator));
    $this->get('/staff/billing/orders?search='.$order->pay_reference)->assertOk()->assertInertia(fn (Page $page) => $page
        ->component('billing/Orders')
        ->where('today', $today)
        ->where('orders.rows.0.bank.reference', $order->pay_reference)
        ->where('orders.rows.0.bank.amount', 4500)
        ->where('orders.rows.0.bank.waiting', true)
        ->where('orders.rows.0.bank.confirm_url', "/staff/billing/orders/{$order->public_id}/bank-transfer"));
    // Found from the bank statement by the reference written on the transfer.
    $this->get('/staff/billing/orders?search='.$order->pay_reference)->assertInertia(fn (Page $page) => $page->where('orders.total', 1));

    $url = "/staff/billing/orders/{$order->public_id}/bank-transfer";
    // Only the order's exact total pays it; a day in the future or a missing reference does not.
    refusedTransfer($url, ['bank_reference' => 'FT26350XK91', 'amount' => 4000, 'received_on' => $today], 'amount');
    refusedTransfer($url, ['bank_reference' => 'FT26350XK91', 'amount' => 4500, 'received_on' => CarbonImmutable::now('Asia/Colombo')->addDay()->format('Y-m-d')], 'received_on');
    refusedTransfer($url, ['bank_reference' => 'X', 'amount' => 4500, 'received_on' => $today], 'bank_reference');
    expect(Payment::query()->count())->toBe(0)->and($order->refresh()->status)->toBe(OrderStatus::Pending);

    $this->post($url, ['bank_reference' => 'FT26350XK91', 'amount' => 4500, 'received_on' => $today])
        ->assertRedirect('/staff/billing/orders');

    $payment = Payment::query()->sole();
    $audit = AuditEntry::query()->where('action', 'billing.bank_transfer.confirmed')->sole();
    expect($order->refresh()->status)->toBe(OrderStatus::Paid)
        ->and($payment->gateway)->toBe('bank_transfer')
        ->and($payment->gateway_reference)->toBe('FT26350XK91')
        ->and($payment->method)->toBe('bank_transfer')
        ->and($payment->amount_minor)->toBe(450_000)
        ->and($payment->status)->toBe(Payment::CONFIRMED)
        ->and($payment->raw_callback)->toMatchArray(['received_on' => $today, 'recorded_by' => $admin->id, 'order_reference' => $order->pay_reference])
        // The same path as a card payment: the ledger, an invoice, the plan's period.
        ->and(LedgerEntry::query()->where('order_id', $order->id)->count())->toBeGreaterThan(0)
        ->and(Invoice::query()->where('order_id', $order->id)->where('kind', Invoice::INVOICE)->count())->toBe(1)
        ->and(app(BusinessPlans::class)->current($business->id)->runEnd?->greaterThan($before ?? CarbonImmutable::now()))->toBeTrue()
        ->and($audit->subject_id)->toBe((string) $order->id)
        ->and($audit->after)->toMatchArray(['bank_reference' => 'FT26350XK91', 'amount_minor' => 450_000, 'order_reference' => $order->pay_reference]);

    // Paid: nothing more to record, and the same statement line cannot pay again.
    refusedTransfer($url, ['bank_reference' => 'FT26350XK92', 'amount' => 4500, 'received_on' => $today], 'order');
    $this->get('/staff/billing/orders?search='.$order->pay_reference)->assertInertia(fn (Page $page) => $page
        ->where('orders.rows.0.bank.waiting', false)
        ->where('orders.rows.0.bank.confirm_url', null)
        ->where('orders.rows.0.payments.0.reference', 'FT26350XK91'));
    expect(Payment::query()->count())->toBe(1);
});

it('uses one bank reference for one order, and still delivers an order that closed while the money was on its way', function (): void {
    bankBusiness();
    orderPlanByBank()->assertCreated();
    orderPlanByBank()->assertCreated();
    [$first, $second] = bankOrders()->orderBy('id')->get()->all();
    app(ExpireOrders::class)->run(CarbonImmutable::now()->addDays(8));
    expect($first->refresh()->status)->toBe(OrderStatus::Cancelled);
    $today = CarbonImmutable::now('Asia/Colombo')->format('Y-m-d');

    signInAsStaff(staffMember(StaffRole::Administrator));
    $this->post("/staff/billing/orders/{$first->public_id}/bank-transfer", ['bank_reference' => 'FT-ONE', 'amount' => 4500, 'received_on' => $today])->assertRedirect('/staff/billing/orders');
    expect($first->refresh()->status)->toBe(OrderStatus::Paid);

    refusedTransfer("/staff/billing/orders/{$second->public_id}/bank-transfer", ['bank_reference' => 'FT-ONE', 'amount' => 4500, 'received_on' => $today], 'bank_reference');
    expect($second->refresh()->status)->not->toBe(OrderStatus::Paid);
});

it('keeps recording a transfer to administrators, and to orders placed for one', function (): void {
    bankBusiness();
    orderPlanByBank()->assertCreated();
    $order = bankOrders()->sole();
    $today = CarbonImmutable::now('Asia/Colombo')->format('Y-m-d');

    // Support sees orders, with the reference, but cannot record money.
    signInAsStaff(staffMember(StaffRole::Support));
    $this->get('/staff/billing/orders?search='.$order->pay_reference)->assertOk()->assertInertia(fn (Page $page) => $page
        ->where('orders.rows.0.bank.reference', $order->pay_reference)
        ->where('orders.rows.0.bank.confirm_url', null));
    $this->post("/staff/billing/orders/{$order->public_id}/bank-transfer", ['bank_reference' => 'FT-TWO', 'amount' => 4500, 'received_on' => $today])->assertForbidden();

    // An order for the gateway's page is not paid this way.
    $order->update(['pay_by' => null]);
    signInAsStaff(staffMember(StaffRole::Administrator));
    refusedTransfer("/staff/billing/orders/{$order->public_id}/bank-transfer", ['bank_reference' => 'FT-TWO', 'amount' => 4500, 'received_on' => $today], 'order');
    expect(Payment::query()->count())->toBe(0);
});

it('refunds a bank transfer with two people; the money goes back by hand, the books are written', function (): void {
    bankBusiness();
    orderPlanByBank()->assertCreated();
    $order = bankOrders()->sole();
    $asker = signInAsStaff(staffMember(StaffRole::Administrator));
    $this->post("/staff/billing/orders/{$order->public_id}/bank-transfer", ['bank_reference' => 'FT-BACK', 'amount' => 4500, 'received_on' => CarbonImmutable::now('Asia/Colombo')->format('Y-m-d')])->assertRedirect('/staff/billing/orders');
    $payment = Payment::query()->sole();

    $refund = app(Refunds::class)->request($order->public_id, $payment->id, $asker->id, 'The business closed before the plan started');
    $approver = staffMember(StaffRole::Administrator);
    $done = app(Refunds::class)->approve($refund->publicId, $approver->id, 'Checked with the owner by phone');

    expect($done->status)->toBe(Refund::REFUNDED)
        ->and($done->gatewayMessage)->toContain('by bank transfer')
        ->and($order->refresh()->status)->toBe(OrderStatus::Refunded)
        ->and(Invoice::query()->where('order_id', $order->id)->where('kind', Invoice::CREDIT_NOTE)->count())->toBe(1);
});
