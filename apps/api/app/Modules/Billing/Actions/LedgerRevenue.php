<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Contracts\LedgerAccount;
use App\Modules\Billing\Contracts\RevenueMonth;
use App\Modules\Billing\Contracts\RevenueReport;
use App\Modules\Billing\Models\LedgerEntry;
use App\Modules\Catalogue\Contracts\Markets;
use Carbon\CarbonImmutable;

/**
 * Sums the ledger by month (K-6-12). A month is a calendar month in the market's time (a payment
 * at 00:10 on the 1st in Colombo belongs to the new month, though it is still the old one in
 * UTC), so each month is read by its own bounds: one grouped query a month, on the
 * (`account`, `occurred_at`) index.
 */
final readonly class LedgerRevenue implements RevenueReport
{
    public function __construct(private Markets $markets) {}

    public function months(int $count): array
    {
        $market = $this->markets->default();
        $start = CarbonImmutable::now($market->timezone)->startOfMonth();

        $months = [];
        for ($i = 0; $i < max(1, min($count, 60)); $i++) {
            $from = $start->subMonthsNoOverflow($i);
            $rows = LedgerEntry::query()
                ->where('occurred_at', '>=', $from->utc())
                ->where('occurred_at', '<', $from->addMonthNoOverflow()->utc())
                ->where('currency', $market->currency->code)
                ->selectRaw('account, direction, SUM(amount_minor) AS total, COUNT(*) AS entries')
                ->groupBy('account', 'direction')
                ->toBase()
                ->get();

            $sum = [];
            $entries = [];
            foreach ($rows as $row) {
                $sum["{$row->account}.{$row->direction}"] = (int) $row->total;
                $entries["{$row->account}.{$row->direction}"] = (int) $row->entries;
            }
            $of = static fn (LedgerAccount $account, string $direction): int => $sum["{$account->value}.{$direction}"] ?? 0;

            $months[] = new RevenueMonth(
                month: $from->format('Y-m'),
                salesMinor: $of(LedgerAccount::Revenue, LedgerEntry::CREDIT),
                refundedMinor: $of(LedgerAccount::Revenue, LedgerEntry::DEBIT),
                taxMinor: $of(LedgerAccount::Tax, LedgerEntry::CREDIT) - $of(LedgerAccount::Tax, LedgerEntry::DEBIT),
                feesMinor: $of(LedgerAccount::GatewayFee, LedgerEntry::DEBIT) - $of(LedgerAccount::GatewayFee, LedgerEntry::CREDIT),
                currency: $market->currency->code,
                // Each payment confirmed debits the gateway's account once; each refund debits revenue once.
                payments: $entries[LedgerAccount::Gateway->value.'.'.LedgerEntry::DEBIT] ?? 0,
                refunds: $entries[LedgerAccount::Revenue->value.'.'.LedgerEntry::DEBIT] ?? 0,
            );
        }

        return $months;
    }
}
