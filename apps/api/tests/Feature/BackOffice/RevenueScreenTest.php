<?php

declare(strict_types=1);

use App\Modules\Billing\Contracts\LedgerAccount;
use App\Modules\Billing\Contracts\RevenueReport;
use App\Modules\Billing\Models\LedgerEntry;
use App\Modules\Identity\Contracts\StaffRole;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Page;

uses(RefreshDatabase::class);

/**
 * Revenue by month (K-6-12, ADM-07): read from the ledger only, a month being a calendar month in
 * Sri Lanka's time.
 */
function ledgerLine(LedgerAccount $account, string $direction, int $minor, string $colomboTime, string $currency = 'LKR'): void
{
    LedgerEntry::query()->create([
        'order_id' => 1, 'payment_id' => 1, 'account' => $account, 'direction' => $direction,
        'amount_minor' => $minor, 'currency' => $currency, 'occurred_at' => CarbonImmutable::parse($colomboTime, 'Asia/Colombo')->utc(),
    ]);
}

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-16 10:00', 'Asia/Colombo'));

    // December: a payment ten minutes into the month in Colombo (still November in UTC), part of it given back, and the gateway's fee.
    ledgerLine(LedgerAccount::Gateway, 'debit', 150_000, '2026-12-01 00:10');
    ledgerLine(LedgerAccount::Revenue, 'credit', 150_000, '2026-12-01 00:10');
    ledgerLine(LedgerAccount::Revenue, 'debit', 50_000, '2026-12-05 09:00');
    ledgerLine(LedgerAccount::Gateway, 'credit', 50_000, '2026-12-05 09:00');
    ledgerLine(LedgerAccount::GatewayFee, 'debit', 4_500, '2026-12-02 03:30');
    ledgerLine(LedgerAccount::Gateway, 'credit', 4_500, '2026-12-02 03:30');
    // November: two payments, one with tax.
    ledgerLine(LedgerAccount::Gateway, 'debit', 70_000, '2026-11-30 23:50');
    ledgerLine(LedgerAccount::Revenue, 'credit', 70_000, '2026-11-30 23:50');
    ledgerLine(LedgerAccount::Gateway, 'debit', 118_000, '2026-11-10 12:00');
    ledgerLine(LedgerAccount::Revenue, 'credit', 100_000, '2026-11-10 12:00');
    ledgerLine(LedgerAccount::Tax, 'credit', 18_000, '2026-11-10 12:00');
    // Another currency is not this market's revenue.
    ledgerLine(LedgerAccount::Revenue, 'credit', 999_900, '2026-12-03 12:00', 'USD');
});

it('sums the ledger by calendar month in the market\'s time', function (): void {
    $months = app(RevenueReport::class)->months(3);

    expect(array_map(static fn ($m): string => $m->month, $months))->toBe(['2026-12', '2026-11', '2026-10'])
        ->and([$months[0]->salesMinor, $months[0]->refundedMinor, $months[0]->netMinor(), $months[0]->taxMinor, $months[0]->feesMinor, $months[0]->payments, $months[0]->refunds])
        ->toBe([150_000, 50_000, 100_000, 0, 4_500, 1, 1])
        ->and([$months[1]->salesMinor, $months[1]->refundedMinor, $months[1]->taxMinor, $months[1]->feesMinor, $months[1]->payments, $months[1]->refunds])
        ->toBe([170_000, 0, 18_000, 0, 2, 0])
        ->and([$months[2]->salesMinor, $months[2]->payments])->toBe([0, 0]);
});

it('shows the revenue screen to those who set prices, with the months and their total', function (): void {
    signInAsStaff(staffMember(StaffRole::Support));
    $this->get('/staff/billing/revenue')->assertForbidden();
    signInAsStaff(staffMember(StaffRole::Moderator));
    $this->get('/staff/billing/revenue')->assertForbidden();

    signInAsStaff(staffMember(StaffRole::Administrator));
    $this->get('/staff/billing/revenue')->assertOk()->assertInertia(fn (Page $page) => $page->component('billing/Revenue')
        ->has('months', 12)
        ->where('timezone', 'Asia/Colombo')
        ->where('months.0.month', '2026-12')
        ->where('months.0.sales', 'Rs. 1,500')
        ->where('months.0.refunded', 'Rs. 500')
        ->where('months.0.net', 'Rs. 1,000')
        ->where('months.0.fees', 'Rs. 45')
        ->where('months.0.empty', false)
        ->where('months.1.sales', 'Rs. 1,700')
        ->where('months.1.tax', 'Rs. 180')
        ->where('months.2.empty', true)
        ->where('total.sales', 'Rs. 3,200')
        ->where('total.net', 'Rs. 2,700')
        ->where('total.payments', 3)
        ->where('total.refunds', 1));
});

it('has every word of the screen in three languages', function (): void {
    foreach (['en', 'si', 'ta'] as $locale) {
        $texts = (array) trans('backoffice::billing', [], $locale);
        expect($texts['revenue_title'] ?? '')->not->toBe('')
            ->and(array_keys((array) ($texts['revenue'] ?? [])))->toBe(['month', 'sales', 'refunded', 'net', 'tax', 'fees', 'payments', 'refunds', 'total'])
            ->and((string) trans('backoffice::ui.nav.revenue', [], $locale))->not->toBe('backoffice::ui.nav.revenue');
    }
});
