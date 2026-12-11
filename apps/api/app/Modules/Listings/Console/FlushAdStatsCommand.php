<?php

declare(strict_types=1);

namespace App\Modules\Listings\Console;

use App\Modules\Listings\Actions\Stats\BufferedAdStats;
use App\Modules\Listings\Contracts\AdStats;
use Illuminate\Console\Command;

/**
 * Writes the buffered counts to the ads' daily rows (K-4-17), every minute. Nothing to do when
 * counts are written as they come (`listings.stats.buffer` direct).
 */
final class FlushAdStatsCommand extends Command
{
    protected $signature = 'listings:stats-flush';

    protected $description = 'Write the buffered ad statistics to listing_daily_stats';

    public function handle(AdStats $stats): int
    {
        if (! $stats instanceof BufferedAdStats || ! $stats->buffered()) {
            $this->line('Counts are written as they come: nothing buffered.');

            return self::SUCCESS;
        }
        $this->info('Rows written: '.$stats->flush());

        return self::SUCCESS;
    }
}
