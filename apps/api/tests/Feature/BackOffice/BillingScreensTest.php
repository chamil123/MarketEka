<?php

declare(strict_types=1);

use App\Modules\Billing\Models\Order;
use App\Modules\Billing\Models\Price;
use App\Modules\Identity\Contracts\StaffRole;
use App\Modules\Identity\Models\User;
use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Listings\Models\Listing;
use App\Shared\Audit\AuditEntry;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Page;

uses(RefreshDatabase::class);

it('shows prices to administrators only, and orders to support too without the grant', function (): void {
    signInAsStaff(staffMember(StaffRole::Moderator));
    $this->get('/staff/billing/orders')->assertForbidden();
    $this->get('/staff/billing/prices')->assertForbidden();

    signInAsStaff(staffMember(StaffRole::Support));
    $this->get('/staff/billing/prices')->assertForbidden();
    $this->get('/staff/billing/orders')->assertOk()->assertInertia(fn (Page $page) => $page->component('billing/Orders')
        ->where('grant_url', null)
        ->has('boosts', 4));
    $this->post('/staff/billing/orders/grant', ['listing' => 'x', 'product' => 'bump', 'reason' => 'Trying without the right'])->assertForbidden();

    signInAsStaff(staffMember(StaffRole::Administrator));
    $this->get('/staff/billing/prices')->assertOk()->assertInertia(fn (Page $page) => $page->component('billing/Prices')
        ->has('products', 10)
        ->where('products.0.code', 'bump')
        ->where('products.0.prices', [])
        ->where('notice_days', 30)
        ->where('groups.0.name', 'Vehicles'));
});

it('publishes a price ahead and withdraws it, with reasons in the audit log', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-10 08:00', 'Asia/Colombo'));
    signInAsStaff(staffMember(StaffRole::Administrator));

    $this->post('/staff/billing/prices', ['product' => 'top_7d', 'amount' => 600, 'starts_on' => '2027-01-02', 'reason' => 'First price of the Top ad'])->assertRedirect();
    expect(staffErrorsOn('/staff/billing/prices'))->toHaveKey('starts_on')
        ->and(Price::query()->count())->toBe(0);

    $this->post('/staff/billing/prices', ['product' => 'top_7d', 'category_id' => null, 'amount' => 600, 'starts_on' => '2027-01-10', 'reason' => 'First price of the Top ad'])
        ->assertRedirect('/staff/billing/prices');
    expect(flashedOn('/staff/billing/prices')['message'] ?? '')->toContain('600');

    $price = Price::query()->sole();
    $this->get('/staff/billing/prices')->assertInertia(fn (Page $page) => $page
        ->where('products.1.prices.0.current', false)
        ->where('products.1.prices.0.cancel_url', "/staff/billing/prices/{$price->id}/cancel"));

    $this->post("/staff/billing/prices/{$price->id}/cancel", ['reason' => 'Wait for the dealer interviews'])->assertRedirect('/staff/billing/prices');
    expect(Price::query()->count())->toBe(0)
        ->and(AuditEntry::query()->whereIn('action', ['billing.price.scheduled', 'billing.price.cancelled'])->orderBy('id')->pluck('reason')->all())
        ->toBe(['First price of the Top ad', 'Wait for the dealer interviews']);
});

it('gives a live ad a boost from its link, and lists the order', function (): void {
    $seller = User::factory()->create(['display_name' => 'Nimal']);
    $ad = Listing::factory()->create(['user_id' => $seller->id, 'status' => ListingStatus::Live, 'published_at' => now(), 'expires_at' => now()->addDays(60), 'slug' => 'toyota-axio-2017']);
    signInAsStaff(staffMember(StaffRole::Administrator));

    $this->post('/staff/billing/orders/grant', ['listing' => 'not an ad', 'product' => 'urgent_7d', 'reason' => 'A launch week gift'])->assertRedirect();
    expect(staffErrorsOn('/staff/billing/orders'))->toHaveKey('listing');

    $link = "https://marketeka.lk/en/ad/toyota-axio-2017-{$ad->public_id}?from=search";
    $this->post('/staff/billing/orders/grant', ['listing' => $link, 'product' => 'urgent_7d', 'reason' => 'A launch week gift'])->assertRedirect('/staff/billing/orders');

    expect($ad->refresh()->urgent_until)->not->toBeNull()
        ->and(Order::query()->sole()->granted_by)->not->toBeNull()
        ->and(AuditEntry::query()->where('action', 'billing.order.granted')->value('reason'))->toBe('A launch week gift');

    $this->get('/staff/billing/orders')->assertInertia(fn (Page $page) => $page
        ->has('orders.rows', 1)
        ->where('orders.rows.0.status', 'paid')
        ->where('orders.rows.0.offer', 'staff_grant')
        ->where('orders.rows.0.items.0.ad.title', $ad->title)
        ->where('orders.rows.0.member.name', 'Nimal')
        ->where('orders.rows.0.reason', 'A launch week gift'));
});
