<?php

declare(strict_types=1);

namespace App\Modules\Search\Engine;

use App\Modules\Search\Actions\Indexer;
use App\Modules\Search\Contracts\SearchUnavailable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

/**
 * The engine for searches that buyers wait on (K-3-13: results pages and similar ads). It asks
 * the search engine; when the engine cannot answer, it answers from the database instead
 * (DatabaseSearch, `limited`), and keeps doing so for `search.fallback.retry_seconds` before it
 * asks the engine again, so that pages do not each wait for a dead engine's time-out. With search
 * switched off (SEARCH_ENGINE=null), every search is a database one.
 *
 * Writes, settings and counts go to the engine unchanged: only reading falls back. With
 * `search.fallback.enabled` false, nothing falls back: an engine failure stays an error (503),
 * and search switched off finds nothing.
 */
final class FallbackEngine implements SearchEngine
{
    public const string DOWN = 'search:engine_down';

    public function __construct(
        private readonly SearchEngine $engine,
        private readonly DatabaseSearch $database,
    ) {}

    public function search(string $index, EngineQuery $query): EngineResult
    {
        if (! config('search.fallback.enabled')) {
            return $this->engine->search($index, $query);
        }
        if ($this->engineFirst()) {
            try {
                return $this->engine->search($index, $query);
            } catch (SearchUnavailable $e) {
                $this->failed($e);
            }
        }

        return $this->fromDatabase(fn (): EngineResult => $this->database->search($query));
    }

    public function searchMany(string $index, array $queries): array
    {
        if (! config('search.fallback.enabled')) {
            return $this->engine->searchMany($index, $queries);
        }
        if ($this->engineFirst()) {
            try {
                return $this->engine->searchMany($index, $queries);
            } catch (SearchUnavailable $e) {
                $this->failed($e);
            }
        }

        return $this->fromDatabase(fn (): array => array_map($this->database->search(...), $queries));
    }

    public function available(): bool
    {
        return $this->engine->available();
    }

    public function exists(string $index): bool
    {
        return $this->engine->exists($index);
    }

    public function create(string $index): void
    {
        $this->engine->create($index);
    }

    public function drop(string $index): void
    {
        $this->engine->drop($index);
    }

    public function configure(string $index, array $settings): void
    {
        $this->engine->configure($index, $settings);
    }

    public function upsert(string $index, array $documents): void
    {
        $this->engine->upsert($index, $documents);
    }

    public function delete(string $index, array $ids): void
    {
        $this->engine->delete($index, $ids);
    }

    public function swap(string $a, string $b): void
    {
        $this->engine->swap($a, $b);
    }

    public function count(string $index): int
    {
        return $this->engine->count($index);
    }

    public function indexes(string $prefix): array
    {
        return $this->engine->indexes($prefix);
    }

    /** Ask the engine: search is on, and it did not fail in the last `retry_seconds`. */
    private function engineFirst(): bool
    {
        return Indexer::enabled() && ! Cache::has(self::DOWN);
    }

    private function failed(SearchUnavailable $e): void
    {
        $seconds = (int) config('search.fallback.retry_seconds');
        if (Cache::add(self::DOWN, true, $seconds)) {
            Log::warning("Search engine not answering; searching the database for {$seconds} s", ['error' => $e->getMessage()]);
        }
    }

    /**
     * @template T
     *
     * @param  callable(): T  $search
     * @return T
     *
     * @throws SearchUnavailable the database cannot answer this query either (a field it cannot read)
     */
    private function fromDatabase(callable $search): mixed
    {
        try {
            return $search();
        } catch (InvalidArgumentException $e) {
            throw new SearchUnavailable("The database cannot answer this search: {$e->getMessage()}", 0, $e);
        }
    }
}
