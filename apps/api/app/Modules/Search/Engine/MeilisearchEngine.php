<?php

declare(strict_types=1);

namespace App\Modules\Search\Engine;

use App\Modules\Search\Contracts\SearchUnavailable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;

/**
 * Meilisearch over its HTTP API, with Laravel's HTTP client (no SDK to keep up to date). Built
 * against Meilisearch 1.58, the version of the Phase 0 spike.
 *
 * Meilisearch applies writes as tasks, one after another. Each write here waits for its task:
 * polling from 20 ms, doubling to half a second, for at most `task_timeout` seconds.
 */
final class MeilisearchEngine implements SearchEngine
{
    public function __construct(
        private readonly string $host,
        private readonly ?string $key = null,
        private readonly int $timeout = 5,
        private readonly int $taskTimeout = 120,
        private readonly float $connectTimeout = 0.5,
    ) {}

    public function available(): bool
    {
        try {
            return $this->call('GET', 'health')->json('status') === 'available';
        } catch (SearchUnavailable) {
            return false;
        }
    }

    public function exists(string $index): bool
    {
        return $this->call('GET', 'indexes/'.rawurlencode($index), allow: [404])->successful();
    }

    public function create(string $index): void
    {
        $this->wait($this->call('POST', 'indexes', ['uid' => $index, 'primaryKey' => 'id']));
    }

    public function drop(string $index): void
    {
        $this->wait($this->call('DELETE', 'indexes/'.rawurlencode($index), allow: [404]), ignore: ['index_not_found']);
    }

    public function configure(string $index, array $settings): void
    {
        $this->wait($this->call('PATCH', 'indexes/'.rawurlencode($index).'/settings', $settings));
    }

    public function upsert(string $index, array $documents): void
    {
        if ($documents !== []) {
            $this->wait($this->call('POST', 'indexes/'.rawurlencode($index).'/documents', $documents));
        }
    }

    public function delete(string $index, array $ids): void
    {
        if ($ids !== []) {
            $this->wait($this->call('POST', 'indexes/'.rawurlencode($index).'/documents/delete-batch', $ids));
        }
    }

    public function swap(string $a, string $b): void
    {
        $this->wait($this->call('POST', 'swap-indexes', [['indexes' => [$a, $b]]]));
    }

    public function count(string $index): int
    {
        return (int) $this->call('GET', 'indexes/'.rawurlencode($index).'/stats')->json('numberOfDocuments', 0);
    }

    public function indexes(string $prefix): array
    {
        $names = [];
        foreach ((array) $this->call('GET', 'indexes?limit=1000')->json('results', []) as $index) {
            $uid = is_array($index) ? (string) ($index['uid'] ?? '') : '';
            if ($uid !== '' && str_starts_with($uid, $prefix)) {
                $names[] = $uid;
            }
        }

        return $names;
    }

    public function search(string $index, EngineQuery $query): EngineResult
    {
        return self::result((array) $this->call('POST', 'indexes/'.rawurlencode($index).'/search', self::body($query))->json());
    }

    public function searchMany(string $index, array $queries): array
    {
        if ($queries === []) {
            return [];
        }
        $answer = $this->call('POST', 'multi-search', [
            'queries' => array_map(static fn (EngineQuery $query): array => ['indexUid' => $index, ...self::body($query)], $queries),
        ]);
        $results = array_values((array) $answer->json('results', []));
        if (count($results) !== count($queries)) {
            throw new SearchUnavailable('Search engine answered '.count($results).' of '.count($queries).' queries');
        }

        return array_map(static fn (mixed $result): EngineResult => self::result((array) $result), $results);
    }

    /**
     * A query as Meilisearch takes it. A limit of 0 asks for the counts alone.
     *
     * @return array<string, mixed>
     */
    private static function body(EngineQuery $query): array
    {
        return array_filter([
            'q' => $query->text,
            'filter' => array_map(self::condition(...), $query->filters),
            'sort' => $query->sort,
            'limit' => $query->limit,
            'offset' => $query->offset,
            'attributesToRetrieve' => $query->fields,
            'facets' => $query->facets,
        ], static fn (mixed $value): bool => $value !== []);
    }

    /**
     * @param  array<int|string, mixed>  $answer
     */
    private static function result(array $answer): EngineResult
    {
        /** @var list<array<string, mixed>> $hits */
        $hits = array_values((array) ($answer['hits'] ?? []));

        $facets = [];
        foreach ((array) ($answer['facetDistribution'] ?? []) as $field => $counts) {
            $facets[(string) $field] = array_map(static fn (mixed $count): int => is_numeric($count) ? (int) $count : 0, (array) $counts);
        }
        $stats = [];
        foreach ((array) ($answer['facetStats'] ?? []) as $field => $range) {
            if (is_array($range) && is_numeric($range['min'] ?? null) && is_numeric($range['max'] ?? null)) {
                $stats[(string) $field] = ['min' => $range['min'] + 0, 'max' => $range['max'] + 0];
            }
        }
        $total = $answer['estimatedTotalHits'] ?? count($hits);
        $took = $answer['processingTimeMs'] ?? 0;

        return new EngineResult($hits, is_numeric($total) ? (int) $total : count($hits), is_numeric($took) ? (int) $took : 0, $facets, $stats);
    }

    /**
     * A condition in Meilisearch's filter syntax: `city_id = 12`, `ad_type IN ["sell", "rent"]`.
     *
     * @param  array{0: string, 1: string, 2: mixed}  $filter
     */
    public static function condition(array $filter): string
    {
        [$field, $op, $value] = $filter;

        return match ($op) {
            '=', '>=', '<=' => "{$field} {$op} ".self::value($value),
            'in' => "{$field} IN [".implode(', ', array_map(self::value(...), (array) $value)).']',
            default => throw new InvalidArgumentException("Unknown filter operator {$op}"),
        };
    }

    private static function value(mixed $value): string
    {
        return match (true) {
            is_bool($value) => $value ? 'true' : 'false',
            is_int($value) => (string) $value,
            is_float($value) => rtrim(rtrim(sprintf('%.6F', $value), '0'), '.'),
            default => '"'.str_replace(['\\', '"'], ['\\\\', '\\"'], is_scalar($value) ? (string) $value : '').'"',
        };
    }

    /**
     * @param  array<int|string, mixed>|null  $body
     * @param  list<int>  $allow  failing statuses that are an answer, not an error
     */
    private function call(string $method, string $path, ?array $body = null, array $allow = []): Response
    {
        try {
            $response = $this->request()->send($method, $path, $body === null ? [] : ['json' => $body]);
        } catch (ConnectionException $e) {
            throw new SearchUnavailable("Search engine not reachable: {$e->getMessage()}", 0, $e);
        }

        if ($response->failed() && ! in_array($response->status(), $allow, true)) {
            $code = $response->json('code');
            throw new SearchUnavailable(sprintf('Search engine refused %s %s: %d %s', $method, strtok($path, '?'), $response->status(), is_string($code) ? $code : ''));
        }

        return $response;
    }

    private function request(): PendingRequest
    {
        $request = Http::baseUrl(rtrim($this->host, '/'))->acceptJson()->asJson()->timeout($this->timeout)->connectTimeout(min($this->connectTimeout, $this->timeout));

        return $this->key === null || $this->key === '' ? $request : $request->withToken($this->key);
    }

    /**
     * Waits until the write's task has been applied.
     *
     * @param  list<string>  $ignore  error codes that mean there was nothing to do
     */
    private function wait(Response $response, array $ignore = []): void
    {
        if ($response->status() === 404) {
            return;
        }
        $task = $response->json('taskUid');
        if (! is_int($task)) {
            throw new SearchUnavailable('Search engine did not accept the write');
        }

        $deadline = microtime(true) + $this->taskTimeout;
        $pause = 20_000;
        while (true) {
            $state = $this->call('GET', "tasks/{$task}");
            $status = $state->json('status');
            if ($status === 'succeeded') {
                return;
            }
            if ($status === 'failed' || $status === 'canceled') {
                $code = $state->json('error.code');
                if (is_string($code) && in_array($code, $ignore, true)) {
                    return;
                }
                throw new SearchUnavailable(sprintf('Search engine task %d %s: %s', $task, $status, is_string($code) ? $code : ''));
            }
            if (microtime(true) > $deadline) {
                throw new SearchUnavailable("Search engine task {$task} not done after {$this->taskTimeout} s");
            }
            usleep($pause);
            $pause = min($pause * 2, 500_000);
        }
    }
}
