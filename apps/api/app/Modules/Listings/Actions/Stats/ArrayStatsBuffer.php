<?php

declare(strict_types=1);

namespace App\Modules\Listings\Actions\Stats;

/** The buffer in this process's memory: for tests, and for a flush in the same process. */
final class ArrayStatsBuffer implements StatsBuffer
{
    /** @var array<string, int> */
    private array $counts = [];

    public function add(string $key, int $by): void
    {
        $this->counts[$key] = ($this->counts[$key] ?? 0) + $by;
    }

    public function drain(): array
    {
        $counts = $this->counts;
        $this->counts = [];

        return $counts;
    }
}
