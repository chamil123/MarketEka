<?php

declare(strict_types=1);

namespace App\Modules\Listings\Actions\Stats;

use App\Modules\Listings\Contracts\AdStat;
use App\Modules\Listings\Models\ListingDailyStat;
use Illuminate\Support\Facades\DB;

/**
 * Adds counts to the ads' daily rows (K-4-16): one row an ad a day, made when first needed, then
 * each figure increased in place. A batch is one transaction.
 */
final class StatsWriter
{
    /**
     * @param  array<string, int>  $counts  "{listing}:{date}:{stat}" => how many more
     * @return int rows changed
     */
    public function write(array $counts): int
    {
        /** @var array<string, array{listing_id: int, date: string, add: array<string, int>}> $rows */
        $rows = [];
        foreach ($counts as $key => $by) {
            $parts = explode(':', (string) $key);
            $stat = AdStat::tryFrom($parts[2] ?? '');
            if (count($parts) !== 3 || ! ctype_digit($parts[0]) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $parts[1]) !== 1 || $stat === null || $by === 0) {
                continue;
            }
            $row = "{$parts[0]}:{$parts[1]}";
            $rows[$row] ??= ['listing_id' => (int) $parts[0], 'date' => $parts[1], 'add' => []];
            $rows[$row]['add'][$stat->value] = ($rows[$row]['add'][$stat->value] ?? 0) + (int) $by;
        }
        if ($rows === []) {
            return 0;
        }

        DB::transaction(static function () use ($rows): void {
            ListingDailyStat::query()->insertOrIgnore(array_values(array_map(static fn (array $row): array => ['listing_id' => $row['listing_id'], 'date' => $row['date']], $rows)));
            foreach ($rows as $row) {
                ListingDailyStat::query()->where('listing_id', $row['listing_id'])->where('date', $row['date'])->incrementEach($row['add']);
            }
        });

        return count($rows);
    }
}
