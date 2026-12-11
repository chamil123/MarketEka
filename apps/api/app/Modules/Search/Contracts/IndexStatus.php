<?php

declare(strict_types=1);

namespace App\Modules\Search\Contracts;

use Carbon\CarbonImmutable;

final readonly class IndexStatus
{
    /**
     * @param  string  $engine  meilisearch, array or null (off)
     * @param  int|null  $documents  ads in the index; null when the engine cannot be reached
     * @param  int  $liveAds  ads search may show, in MySQL
     * @param  int  $waiting  changed ads not in the index yet
     * @param  int  $lagSeconds  the age of the oldest change still waiting; 0 when none waits
     */
    public function __construct(
        public string $engine,
        public string $index,
        public bool $available,
        public ?int $documents,
        public int $liveAds,
        public int $waiting,
        public int $lagSeconds,
        public bool $rebuilding,
        public ?CarbonImmutable $lastSyncAt,
    ) {}

    /** The index is behind by more than the alert threshold (config search.lag.alert_seconds). */
    public function lagging(): bool
    {
        return $this->lagSeconds > (int) config('search.lag.alert_seconds');
    }
}
