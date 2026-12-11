<?php

declare(strict_types=1);

namespace App\Modules\Listings\Actions\Stats;

use App\Modules\Catalogue\Contracts\Markets;
use App\Modules\Listings\Contracts\AdStat;
use App\Modules\Listings\Contracts\AdStats;
use Carbon\CarbonImmutable;

/**
 * Counts for the sellers' figures (K-4-16), through a buffer flushed every minute (K-4-17,
 * `listings:stats-flush`), or straight to the daily rows when there is none
 * (`listings.stats.buffer` direct: development and tests). The day is the market's.
 */
final readonly class BufferedAdStats implements AdStats
{
    public function __construct(
        private ?StatsBuffer $buffer,
        private StatsWriter $writer,
        private Markets $markets,
    ) {}

    public function count(int $listingId, AdStat $stat, int $by = 1): void
    {
        if ($by === 0 || $listingId <= 0) {
            return;
        }
        $key = $listingId.':'.CarbonImmutable::now($this->markets->default()->timezone)->toDateString().':'.$stat->value;
        try {
            if ($this->buffer === null) {
                $this->writer->write([$key => $by]);
            } else {
                $this->buffer->add($key, $by);
            }
        } catch (\Throwable $e) {
            // A figure is not worth failing what the member did.
            report($e);
        }
    }

    /** Writes what the buffer holds. @return int rows changed */
    public function flush(): int
    {
        return $this->buffer === null ? 0 : $this->writer->write($this->buffer->drain());
    }

    public function buffered(): bool
    {
        return $this->buffer !== null;
    }
}
