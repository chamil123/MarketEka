<?php

declare(strict_types=1);

namespace App\Modules\Listings\Actions\Stats;

use Illuminate\Redis\Connections\Connection;
use Illuminate\Support\Str;

/**
 * The buffer in Valkey or Redis (K-4-17): one hash, each count an atomic HINCRBY on its field.
 * The flush renames the hash before reading it, so counts arriving meanwhile start a new one and
 * none is lost. A hash left by a flush that stopped half-way is read by the next [A]: a count may
 * then be written twice, never lost.
 */
final readonly class RedisStatsBuffer implements StatsBuffer
{
    public function __construct(
        private Connection $redis,
        private string $key,
    ) {}

    public function add(string $key, int $by): void
    {
        $this->redis->command('hincrby', [$this->key, $key, $by]);
    }

    public function drain(): array
    {
        $taking = $this->key.':flushing:'.Str::random(12);
        try {
            $this->redis->command('rename', [$this->key, $taking]);
        } catch (\Throwable) {
            // Nothing waiting: RENAME of a missing key is an error.
        }

        $counts = [];
        foreach ($this->leftOver() as $hash) {
            /** @var array<string, string> $fields */
            $fields = (array) $this->redis->command('hgetall', [$hash]);
            foreach ($fields as $field => $value) {
                $counts[(string) $field] = ($counts[(string) $field] ?? 0) + (int) $value;
            }
            $this->redis->command('del', [$hash]);
        }

        return $counts;
    }

    /** @return list<string> the hashes being flushed: this one, and any a stopped flush left */
    private function leftOver(): array
    {
        $prefix = (string) config('database.redis.options.prefix', '');
        $keys = (array) $this->redis->command('keys', [$this->key.':flushing:*']);

        return array_values(array_map(static fn ($key): string => $prefix !== '' && str_starts_with((string) $key, $prefix) ? substr((string) $key, strlen($prefix)) : (string) $key, $keys));
    }
}
