<?php

declare(strict_types=1);

namespace App\Modules\Search\Engine;

/** Search is off (SEARCH_ENGINE=null): nothing is indexed and nothing is found. */
final class NullEngine implements SearchEngine
{
    public function available(): bool
    {
        return false;
    }

    public function exists(string $index): bool
    {
        return false;
    }

    public function create(string $index): void {}

    public function drop(string $index): void {}

    public function configure(string $index, array $settings): void {}

    public function upsert(string $index, array $documents): void {}

    public function delete(string $index, array $ids): void {}

    public function swap(string $a, string $b): void {}

    public function count(string $index): int
    {
        return 0;
    }

    public function indexes(string $prefix): array
    {
        return [];
    }

    public function search(string $index, EngineQuery $query): EngineResult
    {
        return new EngineResult([], 0);
    }

    public function searchMany(string $index, array $queries): array
    {
        return array_map(static fn (EngineQuery $query): EngineResult => new EngineResult([], 0), $queries);
    }
}
