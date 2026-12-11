<?php

declare(strict_types=1);

use App\Modules\Billing\Actions\ExpireOrders;
use App\Modules\Billing\Actions\Reconcile;
use App\Modules\Billing\Contracts\Credits;
use App\Modules\Billing\Contracts\OrderStatus;
use App\Modules\Billing\Contracts\Refunds;
use App\Modules\Billing\Gateways\PayHere;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\LedgerEntry;
use App\Modules\Billing\Models\ListingPromotion;
use App\Modules\Billing\Models\Order;
use App\Modules\Billing\Models\Payment;
use App\Modules\Billing\Models\Price;
use App\Modules\Billing\Models\Product;
use App\Modules\Billing\Models\Refund;
use App\Modules\Identity\Contracts\StaffRole;
use App\Modules\Identity\Models\User;
use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Listings\Models\Listing;
use App\Shared\Audit\AuditEntry;
use App\Shared\Http\ApiException;
use App\Shared\Table\TableQuery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Page;

uses(RefreshDatabase::class);

const PAYHERE_TEST_MERCHANT = '1211149';
const PAYHERE_TEST_SECRET = 'sandbox-secret-for-tests';

beforeEach(function (): void {
    config([
        'features.member_checkout.default' => true,
        'billing.gateway' => 'payhere',
        'billing.payhere' => ['merchant_id' => PAYHERE_TEST_MERCHANT, 'merchant_secret' => PAYHERE_TEST_SECRET, 'app_id' => 'app', 'app_secret' => 'app-secret', 'sandbox' => true, 'notify_url' => null],
        'billing.buyer_email' => 'billing@marketeka.test',
        'billing.reconcile.pause_ms' => 0,
    ]);
});

function payPrice(string $code, int $rupees): void
{
    Price::query()->create(['product_id' => Product::query()->where('code', $code)->value('id'), 'amount_minor' => $rupees * 100, 'currency' => 'LKR', 'effective_from' => now()->subDay()]);
}

/** The signed-in member (+94771234567) and a live ad of theirs. */
function sellerWithAd(): Listing
{
    signInMemberByCode()->assertOk();
    $seller = User::query()->whereHas('phones', fn ($q) => $q->where('e164', '+94771234567'))->sole();

    return Listing::factory()->create(['user_id' => $seller->id, 'status' => ListingStatus::Live, 'published_at' => now()->subDay(), 'expires_at' => now()->addDays(59)]);
}

/** @param  array<string, mixed>  $extra */
function buyBoost(Listing $ad, string $product = 'top_7d', array $extra = []): TestResponse
{
    return test()->withHeaders(fromWebsite())->postJson('/api/v1/me/orders', ['ad' => $ad->public_id, 'product' => $product, 'key' => Str::random(24), ...$extra]);
}

/** A callback as PayHere signs it. */
function payhereNotice(string $orderId, string $amount, string $status = '2', string $paymentId = '320027150501'): TestResponse
{
    $signature = strtoupper(md5(PAYHERE_TEST_MERCHANT.$orderId.$amount.'LKR'.$status.strtoupper(md5(PAYHERE_TEST_SECRET))));

    return test()->post('/api/v1/payments/payhere/notify', [
        'merchant_id' => PAYHERE_TEST_MERCHANT, 'order_id' => $orderId, 'payment_id' => $paymentId, 'payhere_amount' => $amount, 'payhere_currency' => 'LKR',
        'status_code' => $status, 'md5sig' => $signature, 'method' => 'VISA', 'card_holder_name' => 'A PERERA', 'card_no' => '************1292',
    ], ['Accept' => 'application/json']);
}

function fakePayHere(array $search = [], array $refund = ['status' => 1, 'msg' => 'Refund successfully processed', 'data' => 'R-7001']): void
{
    Http::fake([
        'sandbox.payhere.lk/merchant/v1/oauth/token' => Http::response(['access_token' => 'token-1', 'token_type' => 'bearer', 'expires_in' => 599]),
        'sandbox.payhere.lk/merchant/v1/payment/search*' => Http::response($search === [] ? ['status' => -1, 'msg' => 'No payments found', 'data' => null] : ['status' => 1, 'msg' => 'Found', 'data' => $search]),
        'sandbox.payhere.lk/merchant/v1/payment/refund' => Http::response($refund),
    ]);
}

it('sends a member to PayHere with a signed form, and delivers when PayHere says it is paid, once', function (): void {
    payPrice('top_7d', 1500);
    $ad = sellerWithAd();

    $answer = buyBoost($ad)->assertCreated();
    $orderId = (string) $answer->json('data.order.id');
    $fields = $answer->json('data.checkout.fields');
    expect($answer->json('data.order.status'))->toBe('pending')
        ->and($answer->json('data.checkout.method'))->toBe('POST')
        ->and($answer->json('data.checkout.url'))->toBe('https://sandbox.payhere.lk/pay/checkout')
        ->and($fields['amount'])->toBe('1500.00')
        ->and($fields['order_id'])->toBe($orderId)
        ->and($fields['phone'])->toBe('0771234567')
        ->and($fields['email'])->toBe('billing@marketeka.test')
        ->and($fields['return_url'])->toEndWith("/en/account/orders/{$orderId}")
        ->and($fields['notify_url'])->toEndWith('/api/v1/payments/payhere/notify')
        ->and($fields['hash'])->toBe(strtoupper(md5(PAYHERE_TEST_MERCHANT.$orderId.'1500.00LKR'.strtoupper(md5(PAYHERE_TEST_SECRET)))));

    payhereNotice($orderId, '1500.00')->assertOk();
    payhereNotice($orderId, '1500.00')->assertOk();

    $order = Order::query()->where('public_id', $orderId)->sole();
    $payment = Payment::query()->sole();
    expect($order->status)->toBe(OrderStatus::Paid)
        ->and($payment->method)->toBe('VISA')
        ->and($payment->raw_callback)->not->toHaveKey('card_no')->not->toHaveKey('card_holder_name')
        ->and(ListingPromotion::query()->where('listing_id', $ad->id)->count())->toBe(1)
        ->and(LedgerEntry::query()->where('account', 'gateway')->sum('amount_minor'))->toBe(150000);

    $invoice = Invoice::query()->sole();
    expect($invoice->number)->toBe('INV-'.now('Asia/Colombo')->year.'-000001')
        ->and($invoice->total_minor)->toBe(150000)
        ->and($invoice->lines[0]['product'])->toBe('top_7d');

    $this->withHeaders(fromWebsite())->getJson("/api/v1/me/orders/{$orderId}")->assertOk()
        ->assertJsonPath('data.status', 'paid')->assertJsonPath('data.invoice.number', $invoice->number)->assertJsonPath('data.can_pay', false);
    $this->withHeaders(fromWebsite())->getJson("/api/v1/me/invoices/{$invoice->number}")->assertOk()
        ->assertJsonPath('data.lines.0.amount_minor', 150000)->assertJsonPath('data.paid_with', 'VISA')->assertJsonPath('data.seller.name', 'Marketeka')
        ->assertJsonPath('data.kind', 'invoice')->assertJsonPath('data.corrects', null)->assertJsonPath('data.lines.0.name_as_issued', $invoice->lines[0]['name']);
});

it('trusts only a signed callback, records nothing while a payment is pending, and keeps a failed try', function (): void {
    payPrice('bump', 300);
    $orderId = (string) buyBoost(sellerWithAd(), 'bump')->json('data.order.id');

    $this->post('/api/v1/payments/payhere/notify', [
        'merchant_id' => PAYHERE_TEST_MERCHANT, 'order_id' => $orderId, 'payment_id' => 'P-0', 'payhere_amount' => '3.00', 'payhere_currency' => 'LKR',
        'status_code' => '2', 'md5sig' => strtoupper(md5('forged')),
    ], ['Accept' => 'application/json'])->assertStatus(400)->assertJsonPath('error.code', 'invalid_callback');
    expect(Payment::query()->count())->toBe(0);

    payhereNotice($orderId, '300.00', status: '0', paymentId: 'P-1')->assertOk();
    expect(Payment::query()->count())->toBe(0);

    payhereNotice($orderId, '300.00', status: '-2', paymentId: 'P-2')->assertOk();
    expect(Payment::query()->sole()->status)->toBe(Payment::FAILED)
        ->and(Order::query()->sole()->status)->toBe(OrderStatus::Pending);

    // Paying again from the order page: a new form for the same order.
    $this->withHeaders(fromWebsite())->postJson("/api/v1/me/orders/{$orderId}/checkout")->assertOk()->assertJsonPath('data.fields.order_id', $orderId);
    config(['billing.gateway' => null]);
    $this->getJson('/api/v1/me/orders/'.$orderId)->assertJsonPath('data.can_pay', false);
    $this->post('/api/v1/payments/payhere/notify', [], ['Accept' => 'application/json'])->assertNotFound();
});

it('completes a free boost without a gateway, and refuses a paid one while payments are closed', function (): void {
    config(['billing.gateway' => null]);
    payPrice('urgent_7d', 800);
    $ad = sellerWithAd();

    buyBoost($ad, 'urgent_7d')->assertStatus(409)->assertJsonPath('error.code', 'payments_closed');
    expect(Order::query()->count())->toBe(0);

    app(Credits::class)->give($ad->user_id, 'urgent_7d', 1, 30, staffMember(StaffRole::Administrator)->id, 'A free boost to say thank you');
    buyBoost($ad, 'urgent_7d', ['use_credit' => true])->assertCreated()
        ->assertJsonPath('data.order.status', 'paid')->assertJsonPath('data.order.offer', 'credit')->assertJsonPath('data.checkout', null);
    expect(Invoice::query()->count())->toBe(0);

    $this->withHeaders(fromWebsite())->getJson("/api/v1/me/ads/{$ad->public_id}/boosts")->assertOk()
        ->assertJsonPath('data.payments_open', false)->assertJsonPath('data.promo_codes', false);

    config(['features.member_checkout.default' => false]);
    buyBoost($ad, 'urgent_7d')->assertStatus(503);
});

it('cancels an order left unpaid, and still delivers it when the gateway confirms it later', function (): void {
    payPrice('bump', 300);
    $orderId = (string) buyBoost(sellerWithAd(), 'bump')->json('data.order.id');
    $this->travel(3)->hours();

    expect(app(ExpireOrders::class)->run())->toBe(1)
        ->and(Order::query()->sole()->status)->toBe(OrderStatus::Cancelled);
    $this->withHeaders(fromWebsite())->postJson("/api/v1/me/orders/{$orderId}/checkout")->assertStatus(409)->assertJsonPath('error.code', 'order_not_payable');

    payhereNotice($orderId, '300.00')->assertOk();
    expect(Order::query()->sole()->status)->toBe(OrderStatus::Paid)
        ->and(Invoice::query()->count())->toBe(1);
});

it('numbers invoices without gaps, and keeps them as issued', function (): void {
    payPrice('bump', 300);
    $ad = sellerWithAd();
    $first = (string) buyBoost($ad, 'bump')->json('data.order.id');
    $second = (string) buyBoost($ad, 'bump')->json('data.order.id');
    payhereNotice($second, '300.00', paymentId: 'P-20')->assertOk();
    payhereNotice($first, '300.00', paymentId: 'P-10')->assertOk();

    $year = now('Asia/Colombo')->year;
    expect(Invoice::query()->orderBy('sequence')->pluck('number')->all())->toBe(["INV-{$year}-000001", "INV-{$year}-000002"])
        ->and(fn () => Invoice::query()->first()?->update(['total_minor' => 1]))->toThrow(LogicException::class);
});

it('finds a payment whose callback was lost, and writes the gateway fee, in the daily check', function (): void {
    payPrice('bump', 300);
    $orderId = (string) buyBoost(sellerWithAd(), 'bump')->json('data.order.id');
    $this->travel(30)->minutes();
    fakePayHere([[
        'payment_id' => 320027150501, 'order_id' => $orderId, 'date' => now()->toDateTimeString(), 'status' => 'RECEIVED', 'currency' => 'LKR', 'amount' => 300,
        'amount_detail' => ['currency' => 'LKR', 'gross' => 300.0, 'fee' => 10.05, 'net' => 289.95],
        'payment_method' => ['method' => 'VISA', 'card_customer_name' => 'A PERERA', 'card_no' => '************1292'],
    ]]);

    $run = app(Reconcile::class)->run();

    expect($run?->status)->toBe('done')
        ->and($run?->recovered)->toBe(1)
        ->and($run?->fees)->toBe(1)
        ->and($run?->problems[0]['problem'] ?? null)->toBe('missing_callback')
        ->and(Order::query()->sole()->status)->toBe(OrderStatus::Paid)
        ->and(Payment::query()->sole()->fee_minor)->toBe(1005)
        ->and(LedgerEntry::query()->where('account', 'gateway_fee')->sum('amount_minor'))->toBe(1005);
    Http::assertSent(fn ($request) => str_contains($request->url(), 'payment/search') && $request->hasHeader('Authorization', 'Bearer token-1'));
});

it('refunds only when a second staff member approves, and then writes it back everywhere', function (): void {
    payPrice('top_7d', 1500);
    $orderId = (string) buyBoost(sellerWithAd())->json('data.order.id');
    payhereNotice($orderId, '1500.00')->assertOk();
    $payment = Payment::query()->sole();
    $support = staffMember(StaffRole::Support);
    $admin = staffMember(StaffRole::Administrator);
    fakePayHere();

    $refund = app(Refunds::class)->request($orderId, $payment->id, $support->id, 'The buyer paid but the ad was removed the same day');
    expect(fn () => app(Refunds::class)->request($orderId, $payment->id, $admin->id, 'Asking a second time for the same payment'))->toThrow(ApiException::class);
    expect(fn () => app(Refunds::class)->approve($refund->publicId, $support->id, 'I checked it myself and agree'))->toThrow(ApiException::class);
    Http::assertNothingSent();

    $done = app(Refunds::class)->approve($refund->publicId, $admin->id, 'Checked: the ad was removed by our team');
    $year = now('Asia/Colombo')->year;
    expect($done->status)->toBe(Refund::REFUNDED)
        ->and($done->gatewayReference)->toBe('R-7001')
        ->and(app(Refunds::class)->list(new TableQuery(filters: ['status' => 'refunded']))->total)->toBe(1)
        ->and(Order::query()->sole()->status)->toBe(OrderStatus::Refunded)
        ->and(Invoice::query()->where('kind', Invoice::CREDIT_NOTE)->value('number'))->toBe("CN-{$year}-000001")
        ->and(LedgerEntry::query()->where('account', 'revenue')->where('direction', 'debit')->sum('amount_minor'))->toBe(150000)
        ->and(AuditEntry::query()->whereIn('action', ['billing.refund.requested', 'billing.refund.approved'])->count())->toBe(2);
    Http::assertSent(fn ($request) => str_contains($request->url(), 'payment/refund') && $request['payment_id'] === '320027150501');

    $this->withHeaders(fromWebsite())->getJson("/api/v1/me/orders/{$orderId}")->assertJsonPath('data.status', 'refunded')->assertJsonPath('data.credit_notes.0.number', "CN-{$year}-000001");
});

it('shows a member only their own orders and invoices', function (): void {
    payPrice('bump', 300);
    $orderId = (string) buyBoost(sellerWithAd(), 'bump')->json('data.order.id');
    payhereNotice($orderId, '300.00')->assertOk();
    $number = Invoice::query()->value('number');

    $this->withHeaders(fromWebsite())->getJson('/api/v1/me/orders')->assertOk()->assertJsonPath('data.0.id', $orderId)->assertJsonPath('data.0.invoice.number', $number)->assertJsonPath('meta.total', 1);
    $this->withHeaders(fromWebsite())->getJson('/api/v1/me/orders?page=2')->assertOk()->assertJsonCount(0, 'data')->assertJsonPath('meta.page', 2);
    $this->withHeaders(fromWebsite())->getJson('/api/v1/me/orders?page=0')->assertUnprocessable();

    // As a PDF file, in the member's language (K-6-05).
    $pdf = $this->withHeaders(fromWebsite(['Accept-Language' => 'si']))->get("/api/v1/me/invoices/{$number}/pdf")->assertOk()
        ->assertHeader('Content-Type', 'application/pdf')
        ->assertHeader('Content-Disposition', "attachment; filename=\"{$number}.pdf\"");
    expect(str_starts_with((string) $pdf->getContent(), '%PDF-'))->toBeTrue();

    actAs('+94770000001');
    $this->withHeaders(fromWebsite())->getJson("/api/v1/me/orders/{$orderId}")->assertNotFound();
    $this->withHeaders(fromWebsite())->getJson("/api/v1/me/invoices/{$number}")->assertNotFound();
    $this->withHeaders(fromWebsite())->getJson("/api/v1/me/invoices/{$number}/pdf")->assertNotFound();
    $this->withHeaders(fromWebsite())->getJson('/api/v1/me/orders')->assertJsonPath('meta.total', 0);
});

it('computes PayHere amounts both ways without floating point', function (): void {
    expect(PayHere::decimal(150000))->toBe('1500.00')
        ->and(PayHere::decimal(5))->toBe('0.05')
        ->and(PayHere::minor('1500.5'))->toBe(150050)
        ->and(PayHere::minor('10.05'))->toBe(1005)
        ->and(PayHere::minor('1,500.00'))->toBeNull();
});

it('lets support ask for a refund in the back office and only another administrator decide it', function (): void {
    payPrice('bump', 300);
    $orderId = (string) buyBoost(sellerWithAd(), 'bump')->json('data.order.id');
    payhereNotice($orderId, '300.00')->assertOk();
    fakePayHere();
    $payment = Payment::query()->sole();

    signInAsStaff(staffMember(StaffRole::Support));
    $this->get('/staff/billing/orders')->assertOk()->assertInertia(fn (Page $page) => $page->component('billing/Orders')
        ->where('orders.rows.0.payments.0.reference', '320027150501')
        ->where('orders.rows.0.payments.0.refund_url', "/staff/billing/orders/{$orderId}/refund"));
    $this->post("/staff/billing/orders/{$orderId}/refund", ['payment' => $payment->id, 'reason' => 'Charged twice by mistake, says the member'])->assertRedirect('/staff/billing/refunds');
    $refund = Refund::query()->sole();
    $this->post("/staff/billing/refunds/{$refund->public_id}/approve", ['reason' => 'I would like to approve it'])->assertForbidden();

    $admin = signInAsStaff(staffMember(StaffRole::Administrator));
    $this->get('/staff/billing/refunds')->assertOk()->assertInertia(fn (Page $page) => $page->component('billing/Refunds')
        ->where('refunds.rows.0.status', 'requested')
        ->where('refunds.rows.0.approve_url', "/staff/billing/refunds/{$refund->public_id}/approve"));
    $this->post("/staff/billing/refunds/{$refund->public_id}/approve", ['reason' => 'Checked the two payments'])->assertRedirect('/staff/billing/refunds');

    expect($refund->refresh()->status)->toBe(Refund::REFUNDED)
        ->and($refund->approved_by)->toBe($admin->id);
});
