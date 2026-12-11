<?php

declare(strict_types=1);

use App\Modules\Billing\Actions\PlanReminders;
use App\Modules\Billing\Actions\RecordPayment;
use App\Modules\Billing\Contracts\BusinessPlans;
use App\Modules\Billing\Contracts\GatewayOutcome;
use App\Modules\Billing\Contracts\GatewayPayment;
use App\Modules\Billing\Contracts\OrderOffer;
use App\Modules\Billing\Contracts\Orders;
use App\Modules\Billing\Contracts\OrderStatus;
use App\Modules\Billing\Models\LedgerEntry;
use App\Modules\Billing\Models\Order;
use App\Modules\Billing\Models\Plan;
use App\Modules\Billing\Models\Price;
use App\Modules\Billing\Models\Product;
use App\Modules\Business\Contracts\BusinessType;
use App\Modules\Business\Models\Business;
use App\Modules\Catalogue\Contracts\Categories;
use App\Modules\Catalogue\Contracts\Markets;
use App\Modules\Identity\Contracts\StaffRole;
use App\Modules\Identity\Contracts\VerificationStatus;
use App\Modules\Identity\Events\BusinessVerificationChanged;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Models\UserVerification;
use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Listings\Models\Listing;
use App\Modules\Notifications\Actions\NoticeText;
use App\Modules\Notifications\Contracts\NoticeType;
use App\Modules\Notifications\Models\MemberNotification;
use App\Shared\Audit\AuditEntry;
use App\Shared\I18n\Locale;
use App\Shared\Limits\PlanAllowance;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Page;
use Tests\Support\TestPhotos;

/*
 * Business plans (K-6-09, PAY-04, MR3) and the launch offer (D11): prepaid periods that follow each
 * other and never renew by themselves; the first verified businesses get Business Pro free for 12
 * months; staff can give a plan with a reason; reminders before the plans run out; live-ad limits
 * only once they are switched on (BR2); the prices of what is sold on the price page (BR9).
 */

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Storage::fake('local');
    config(['features.business_accounts.default' => true]);
});

/** A business that staff have just verified (K-5-01), without its papers: the event the approval sends. */
function planBusiness(?User $owner = null, string $name = 'Lanka Motors'): Business
{
    $owner ??= User::factory()->create();
    $business = Business::query()->create([
        'market_id' => app(Markets::class)->default()->id,
        'owner_user_id' => $owner->id,
        'name' => $name,
        'slug' => Str::slug($name),
        'type' => BusinessType::SoleProprietorship,
        'registration_no' => 'WCO/'.Str::upper(Str::random(6)),
        'verification_status' => 'pending',
        'status' => 'active',
    ]);
    verificationOf($business, VerificationStatus::Approved);

    return $business->refresh();
}

function verificationOf(Business $business, VerificationStatus $status): void
{
    event(new BusinessVerificationChanged($business->owner_user_id, $business->id, (string) Str::ulid(), $status, $business->name));
}

function givePlan(Business $business, string $product = 'plan_plus_1m', string $reason = 'A month to try the business tools'): void
{
    app(Orders::class)->grantPlan($business->id, $product, staffMember(StaffRole::Administrator)->id, $reason);
}

it('gives a newly verified business Business Pro free for 12 months (D11), once, and tells its owner', function (): void {
    $this->freezeSecond();
    $business = planBusiness();

    $plan = app(BusinessPlans::class)->current($business->id);
    expect($plan->code)->toBe('pro')
        ->and($plan->name)->toBe('Business Pro')
        ->and($plan->offer)->toBe(OrderOffer::LaunchOffer)
        ->and($plan->until?->equalTo(now()->addDays(365)))->toBeTrue()
        ->and($plan->features['live_ads'])->toBe(200);

    // Recorded as an order that cost nothing: paid at once, no money moved, so nothing in the ledger.
    $order = Order::query()->sole();
    expect($order->offer)->toBe(OrderOffer::LaunchOffer)
        ->and($order->status)->toBe(OrderStatus::Paid)
        ->and($order->total_minor)->toBe(0)
        ->and($order->business_id)->toBe($business->id)
        ->and($order->user_id)->toBe($business->owner_user_id)
        ->and(LedgerEntry::query()->count())->toBe(0)
        ->and(MemberNotification::query()->where('user_id', $business->owner_user_id)->where('type', 'business_plan_offer')->exists())->toBeTrue();

    // The notice names the plan in the reader's language, and leads to the business page.
    $notice = MemberNotification::query()->where('type', 'business_plan_offer')->sole();
    $sinhala = app(NoticeText::class)->of(NoticeType::BusinessPlanOffer, $notice->data, Locale::Sinhala);
    expect($sinhala['title'])->toBe('දියත් කිරීමේ දීමනාව: Business Pro සැලැස්ම නොමිලේ')
        ->and($sinhala['path'])->toBe('/account/business')
        ->and(app(NoticeText::class)->of(NoticeType::BusinessPlanOffer, $notice->data, Locale::English)['title'])->toBe('Launch offer: Business Pro free');

    // A withdrawn badge leaves Business Free; verified again, the offer is not given twice.
    verificationOf($business, VerificationStatus::Revoked);
    expect(app(BusinessPlans::class)->current($business->id)->code)->toBe('free');
    verificationOf($business, VerificationStatus::Approved);
    expect(Order::query()->count())->toBe(1)
        ->and(app(BusinessPlans::class)->current($business->id)->code)->toBe('pro');
});

it('gives the launch offer to the first businesses only, and not while its flag is off', function (): void {
    config(['billing.launch_offer.businesses' => 2]);
    planBusiness(name: 'First Motors');
    planBusiness(name: 'Second Motors');
    $third = planBusiness(name: 'Third Motors');

    expect(app(BusinessPlans::class)->launchOffersGiven())->toBe(2)
        ->and(app(BusinessPlans::class)->current($third->id)->code)->toBe('free')
        ->and(app(BusinessPlans::class)->current($third->id)->until)->toBeNull();

    config(['billing.launch_offer.businesses' => 300, 'features.launch_offer.default' => false]);
    $fourth = planBusiness(name: 'Fourth Motors');
    expect(app(BusinessPlans::class)->current($fourth->id)->code)->toBe('free')
        ->and(Order::query()->count())->toBe(2);
});

it('lets staff give a verified business a plan that follows the plans it has, with a reason, audited', function (): void {
    $this->freezeSecond();
    $business = planBusiness();
    $admin = staffMember(StaffRole::Administrator);

    expect(fn () => app(Orders::class)->grantPlan($business->id, 'plan_plus_1m', $admin->id, 'short'))->toThrow(ValidationException::class)
        ->and(fn () => app(Orders::class)->grantPlan($business->id, 'top_7d', $admin->id, 'Not a plan at all, a boost'))->toThrow(ValidationException::class);

    $order = app(Orders::class)->grantPlan($business->id, 'plan_plus_1m', $admin->id, 'Compensation for a week of downtime');
    $item = $order->items[0];
    // After the launch offer's 365 days, for 30.
    expect($order->offer)->toBe(OrderOffer::StaffGrant)
        ->and($item->startsAt?->equalTo(now()->addDays(365)))->toBeTrue()
        ->and($item->endsAt?->equalTo(now()->addDays(395)))->toBeTrue();

    $plan = app(BusinessPlans::class)->current($business->id);
    expect($plan->code)->toBe('pro')
        ->and($plan->until?->equalTo(now()->addDays(365)))->toBeTrue()
        ->and($plan->runEnd?->equalTo(now()->addDays(395)))->toBeTrue();

    $entry = AuditEntry::query()->where('action', 'billing.order.granted')->sole();
    expect($entry->reason)->toBe('Compensation for a week of downtime')
        ->and($entry->after['business'] ?? null)->toBe($business->public_id)
        ->and(MemberNotification::query()->where('user_id', $business->owner_user_id)->where('type', 'business_plan_booked')->exists())->toBeTrue();

    $this->travel(366)->days();
    $plan = app(BusinessPlans::class)->current($business->id);
    expect($plan->code)->toBe('plus')
        ->and($plan->offer)->toBe(OrderOffer::StaffGrant);

    // Only a verified business.
    verificationOf($business, VerificationStatus::Revoked);
    expect(fn () => givePlan($business))->toThrow(ValidationException::class);
});

it('reminds a business before its plans run out, once for each reminder, and charges nothing', function (): void {
    $this->freezeSecond();
    config(['features.launch_offer.default' => false]);
    $business = planBusiness();
    givePlan($business); // 30 days
    $ending = fn () => MemberNotification::query()->where('user_id', $business->owner_user_id)->where('type', 'business_plan_ending')->count();

    expect(app(PlanReminders::class)->send())->toBe(0);

    $this->travel(17)->days(); // 13 days left: the 14-day reminder
    expect(app(PlanReminders::class)->send())->toBe(1)
        ->and(app(PlanReminders::class)->send())->toBe(0)
        ->and($ending())->toBe(1);

    $this->travel(11)->days(); // 2 days left: the 3-day one
    expect(app(PlanReminders::class)->send())->toBe(1)
        ->and($ending())->toBe(2)
        ->and(Order::query()->count())->toBe(1);

    $this->artisan('billing:plan-reminders')->assertSuccessful();
});

it('does not remind a business whose next plan follows', function (): void {
    $this->freezeSecond();
    config(['features.launch_offer.default' => false]);
    $business = planBusiness();
    givePlan($business);
    givePlan($business, reason: 'A second month, as agreed');

    $this->travel(17)->days();
    expect(app(PlanReminders::class)->send())->toBe(0);

    $this->travel(30)->days(); // the second month has 13 days left
    expect(app(PlanReminders::class)->send())->toBe(1);
});

it('limits live ads by the plan only once plan limits are switched on (BR2)', function (): void {
    signInMemberByCode()->assertOk();
    $member = User::query()->whereHas('phones', fn ($q) => $q->where('e164', '+94771234567'))->sole();
    planBusiness($member);
    $quote = fn () => test()->withHeaders(fromWebsite())->getJson('/api/v1/posting/quote?category=cars');

    expect(app(PlanAllowance::class)->liveAds($member->id))->toBeNull();
    $quote()->assertOk();

    config(['features.plan_limits.default' => true]);
    expect(app(PlanAllowance::class)->liveAds($member->id))->toBe(200)
        ->and(app(PlanAllowance::class)->liveAds(User::factory()->create()->id))->toBeNull();

    $pro = Plan::query()->where('code', 'pro')->sole();
    $pro->update(['features' => [...$pro->features, 'live_ads' => 2]]);
    Listing::factory()->status(ListingStatus::Live)->state(['user_id' => $member->id])->create();
    Listing::factory()->status(ListingStatus::Sold)->state(['user_id' => $member->id])->create(); // sold ads do not count
    $quote()->assertOk();

    Listing::factory()->status(ListingStatus::PendingReview)->state(['user_id' => $member->id])->create();
    $quote()->assertStatus(409)->assertJsonPath('error.code', 'plan_limit_reached')
        ->assertJsonPath('error.message', 'Your plan allows 2 live ads. End or mark one as sold, or choose a bigger plan.');
});

it('shows a verified business its plan, and no one else', function (): void {
    signInMemberByCode()->assertOk();
    $member = User::query()->whereHas('phones', fn ($q) => $q->where('e164', '+94771234567'))->sole();
    $plan = fn () => test()->withHeaders(fromWebsite())->getJson('/api/v1/me/plan');

    $plan()->assertNotFound();

    $this->freezeSecond();
    planBusiness($member);
    $plan()->assertOk()
        ->assertJsonPath('data.code', 'pro')
        ->assertJsonPath('data.name', 'Business Pro')
        ->assertJsonPath('data.offer', 'launch_offer')
        ->assertJsonPath('data.until', now()->addDays(365)->toIso8601ZuluString())
        ->assertJsonPath('data.booked_until', now()->addDays(365)->toIso8601ZuluString())
        ->assertJsonPath('data.features.live_ads', 200)
        ->assertJsonPath('data.limits', false);

    config(['features.business_accounts.default' => false]);
    $plan()->assertStatus(503)->assertJsonPath('error.code', 'feature_off');
});

it('lists on the price page each product with a price, a new price before it starts (BR9)', function (): void {
    $this->travelTo('2026-12-10 06:00:00');
    test()->getJson('/api/v1/prices')->assertOk()->assertJsonPath('data.products', [])->assertJsonPath('data.notice_days', 30);

    $id = fn (string $code) => Product::query()->where('code', $code)->value('id');
    Price::query()->create(['product_id' => $id('bump'), 'category_id' => null, 'amount_minor' => 30_000, 'currency' => 'LKR', 'effective_from' => now()->subDay()]);
    Price::query()->create(['product_id' => $id('top_7d'), 'category_id' => app(Categories::class)->posting('vehicles')?->categoryId, 'amount_minor' => 150_000, 'currency' => 'LKR', 'effective_from' => '2027-01-09 18:30:00']);

    test()->withHeaders(['X-Locale' => 'si'])->getJson('/api/v1/prices')->assertOk()
        ->assertJsonPath('data.currency', 'LKR')
        ->assertJsonCount(2, 'data.products')
        ->assertJsonPath('data.products.0.code', 'bump')
        ->assertJsonPath('data.products.0.kind', 'boost')
        ->assertJsonPath('data.products.0.prices', [['category' => null, 'amount_minor' => 30_000, 'starts_at' => '2026-12-09T06:00:00Z', 'current' => true]])
        ->assertJsonPath('data.products.1.code', 'top_7d')
        ->assertJsonPath('data.products.1.name', 'ඉහළ දැන්වීම, දින 7')
        ->assertJsonPath('data.products.1.prices.0.category.name', 'වාහන')
        ->assertJsonPath('data.products.1.prices.0.starts_at', '2027-01-09T18:30:00Z')
        ->assertJsonPath('data.products.1.prices.0.current', false);
});

it('shows staff a verified business\'s plan, and lets those who may give one', function (): void {
    signInMemberByCode()->assertOk();
    $member = User::query()->whereHas('phones', fn ($q) => $q->where('e164', '+94771234567'))->sole();
    test()->withHeaders(fromWebsite())->post('/api/v1/me/business', [
        'name' => 'Lanka Motors', 'type' => 'sole_proprietorship', 'registration_no' => 'WCO/12345', 'document' => 'business_registration',
        'photos' => [UploadedFile::fake()->createWithContent('paper.jpg', TestPhotos::jpegWithGps())],
    ], ['Accept' => 'application/json'])->assertStatus(202);
    $verification = UserVerification::query()->where('user_id', $member->id)->sole();

    // A moderator verifies; the launch offer follows. They may not give plans.
    signInAsStaff(staffMember(StaffRole::Moderator));
    $this->post("/staff/businesses/{$verification->public_id}/approve")->assertRedirect('/staff/businesses');
    $this->get("/staff/businesses/{$verification->public_id}")->assertOk()->assertInertia(fn (Page $page) => $page
        ->where('plan.name', 'Business Pro')
        ->where('plan.offer', 'launch_offer')
        ->where('plan.grant_url', null)
        ->has('plan.orders', 1));
    $this->post("/staff/businesses/{$verification->public_id}/plan", ['product' => 'plan_plus_1m', 'reason' => 'A month to try the tools'])->assertForbidden();

    signInAsStaff(staffMember(StaffRole::Administrator));
    $this->get("/staff/businesses/{$verification->public_id}")->assertInertia(fn (Page $page) => $page
        ->where('plan.grant_url', "/staff/businesses/{$verification->public_id}/plan")
        ->where('plan.products.0.code', 'plan_plus_1m'));
    $this->from("/staff/businesses/{$verification->public_id}")->post("/staff/businesses/{$verification->public_id}/plan", ['product' => 'plan_plus_1m', 'reason' => 'short']);
    $this->get("/staff/businesses/{$verification->public_id}")->assertInertia(fn (Page $page) => $page->has('errors.reason'));
    $this->post("/staff/businesses/{$verification->public_id}/plan", ['product' => 'plan_plus_1m', 'reason' => 'Compensation for a week of downtime'])
        ->assertRedirect("/staff/businesses/{$verification->public_id}");

    expect(Order::query()->where('offer', OrderOffer::StaffGrant->value)->sole()->business_id)->not->toBeNull()
        ->and(AuditEntry::query()->where('action', 'billing.order.granted')->sole()->reason)->toBe('Compensation for a week of downtime');
});

it('lets the owner of a verified business buy a plan on the website, from when its plans run out (K-6-09)', function (): void {
    $this->freezeSecond();
    config([
        'features.member_checkout.default' => true,
        'billing.gateway' => 'payhere',
        'billing.payhere' => ['merchant_id' => '1211149', 'merchant_secret' => 'sandbox-secret-for-tests', 'app_id' => 'app', 'app_secret' => 'app-secret', 'sandbox' => true, 'notify_url' => null],
    ]);
    Price::query()->create(['product_id' => Product::query()->where('code', 'plan_plus_1m')->value('id'), 'amount_minor' => 450_000, 'currency' => 'LKR', 'effective_from' => now()->subDay()]);

    // Not yet a business: nothing to buy.
    signInMemberByCode()->assertOk();
    $this->withHeaders(fromWebsite())->getJson('/api/v1/me/plan/offer')->assertNotFound();

    $owner = User::query()->whereHas('phones', fn ($q) => $q->where('e164', '+94771234567'))->sole();
    $business = planBusiness($owner);
    $launchEnds = app(BusinessPlans::class)->current($business->id)->until;

    $this->withHeaders(fromWebsite())->getJson('/api/v1/me/plan/offer')->assertOk()
        ->assertJsonPath('data.business.name', 'Lanka Motors')
        ->assertJsonPath('data.plan.code', 'pro')
        ->assertJsonPath('data.plans.0.product', 'plan_plus_1m')
        ->assertJsonPath('data.plans.0.price.amount_minor', 450_000)
        ->assertJsonCount(1, 'data.plans')
        ->assertJsonPath('data.starts_at', $launchEnds?->toIso8601ZuluString())
        ->assertJsonPath('data.payments_open', true);

    $key = Str::random(24);
    $bought = $this->withHeaders(fromWebsite())->postJson('/api/v1/me/plan/orders', ['product' => 'plan_plus_1m', 'key' => $key])->assertCreated()
        ->assertJsonPath('data.order.status', 'pending')
        ->assertJsonPath('data.order.total_minor', 450_000)
        ->assertJsonPath('data.order.items.0.starts_at', $launchEnds?->toIso8601ZuluString())
        ->assertJsonPath('data.checkout.method', 'POST')
        ->assertJsonPath('data.checkout.url', 'https://sandbox.payhere.lk/pay/checkout');
    // The same key again: the same order.
    $this->withHeaders(fromWebsite())->postJson('/api/v1/me/plan/orders', ['product' => 'plan_plus_1m', 'key' => $key])->assertCreated()
        ->assertJsonPath('data.order.id', $bought->json('data.order.id'));
    // A boost is not a plan, and a code needs its switch.
    $this->withHeaders(fromWebsite())->postJson('/api/v1/me/plan/orders', ['product' => 'top_7d', 'key' => Str::random(24)])->assertConflict()->assertJsonPath('error.code', 'not_for_sale');
    $this->withHeaders(fromWebsite())->postJson('/api/v1/me/plan/orders', ['product' => 'plan_plus_1m', 'promo_code' => 'LAUNCH', 'key' => Str::random(24)])->assertConflict()->assertJsonPath('error.code', 'promo_unknown');

    $order = Order::query()->where('public_id', $bought->json('data.order.id'))->sole();
    app(RecordPayment::class)->record('payhere', new GatewayPayment($order->public_id, 'PH-PLAN-1', GatewayOutcome::Paid, 450_000, 'LKR', 'VISA', ['status_code' => 2]));

    expect($order->refresh()->status)->toBe(OrderStatus::Paid)
        ->and($order->business_id)->toBe($business->id)
        ->and(app(BusinessPlans::class)->current($business->id)->runEnd?->equalTo($launchEnds?->addDays(30)))->toBeTrue();
    $this->withHeaders(fromWebsite())->getJson('/api/v1/me/plan/offer')->assertOk()
        ->assertJsonPath('data.plan.booked_until', $launchEnds?->addDays(30)->toIso8601ZuluString());
});

it('keeps plan buying closed while checkout is off', function (): void {
    signInMemberByCode()->assertOk();
    planBusiness(User::query()->whereHas('phones', fn ($q) => $q->where('e164', '+94771234567'))->sole());

    $this->withHeaders(fromWebsite())->getJson('/api/v1/me/plan/offer')->assertServiceUnavailable();
    $this->withHeaders(fromWebsite())->postJson('/api/v1/me/plan/orders', ['product' => 'plan_plus_1m', 'key' => Str::random(24)])->assertServiceUnavailable();
});
