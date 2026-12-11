<?php

declare(strict_types=1);

namespace App\Modules\Listings\Actions\Stats;

/**
 * Where counts wait to be written (K-4-17; 11 §15 "incremented in Valkey and flushed in batches"):
 * a sum per key ("{listing}:{date}:{stat}"), taken out whole by the flush.
 */
interface StatsBuffer
{
    public function add(string $key, int $by): void;

    /**
     * Everything waiting, and empties the buffer: what is added meanwhile waits for the next.
     *
     * @return array<string, int>
     */
    public function drain(): array;
}
