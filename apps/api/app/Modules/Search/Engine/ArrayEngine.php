<?php

declare(strict_types=1);

namespace App\Modules\Search\Engine;

use App\Modules\Search\Contracts\SearchUnavailable;

/**
 * An engine in memory, for tests (SEARCH_ENGINE=array). It keeps Meilisearch's rules where the
 * code depends on them, and nothing else:
 *
 *   - a write to an index that does not exist creates it, without settings (as Meilisearch does);
 *   - a query matches when every word is a word of a searchable field, the last one as its start,
 *     or one of the word's synonyms is (a synonym of several words as a phrase; a synonym whose
 *     key is several words of the query is not looked up);
 *   - settings change only where sent;
 *   - facet counts are exact, and every value is counted (no `maxValuesPerFacet`);
 *   - no typo tolerance and no relevance: hits come in `id` order unless sorted, and the index's
 *     ranking rules (freshness, quality: K-3-08) are not applied;
 *   - a sorted query puts documents without the sort field last, in either direction.
 *
 * The real engine's matching is checked by the tests that run against Meilisearch.
 */
final class ArrayEngine implements SearchEngine
{
    /** @var array<string, array{settings: array<string, mixed>, documents: array<int|string, array<string, mixed>>}> */
    private array $indexes = [];

    /** @var list<string> every write, as "operation index", for tests that check what was sent */
    public array $log = [];

    public bool $down = false;

    public function available(): bool
    {
        return ! $this->down;
    }

    public function exists(string $index): bool
    {
        $this->reach();

        return isset($this->indexes[$index]);
    }

    public function create(string $index): void
    {
        $this->write('create', $index);
        $this->indexes[$index] = ['settings' => [], 'documents' => []];
    }

    public function drop(string $index): void
    {
        $this->write('drop', $index);
        unset($this->indexes[$index]);
    }

    public function configure(string $index, array $settings): void
    {
        $this->write('configure', $index);
        // Meilisearch changes only the settings it is sent.
        $this->indexes[$index]['settings'] = [...$this->indexes[$index]['settings'] ?? [], ...$settings];
        $this->indexes[$index]['documents'] ??= [];
    }

    public function upsert(string $index, array $documents): void
    {
        $this->write('upsert', $index);
        $this->indexes[$index] ??= ['settings' => [], 'documents' => []];
        foreach ($documents as $document) {
            $id = $document['id'];
            $this->indexes[$index]['documents'][is_int($id) ? $id : (string) (is_scalar($id) ? $id : '')] = $document;
        }
        ksort($this->indexes[$index]['documents']);
    }

    public function delete(string $index, array $ids): void
    {
        $this->write('delete', $index);
        foreach ($ids as $id) {
            unset($this->indexes[$index]['documents'][$id]);
        }
    }

    public function swap(string $a, string $b): void
    {
        $this->write('swap', "{$a} {$b}");
        [$this->indexes[$a], $this->indexes[$b]] = [$this->indexes[$b], $this->indexes[$a]];
    }

    public function count(string $index): int
    {
        $this->reach();

        return count($this->indexes[$index]['documents'] ?? []);
    }

    public function indexes(string $prefix): array
    {
        $this->reach();

        return array_values(array_filter(array_keys($this->indexes), static fn (string $name): bool => str_starts_with($name, $prefix)));
    }

    /**
     * The documents of an index, by id (for tests).
     *
     * @return array<int|string, array<string, mixed>>
     */
    public function documents(string $index): array
    {
        return $this->indexes[$index]['documents'] ?? [];
    }

    /** @return array<string, mixed> */
    public function settings(string $index): array
    {
        return $this->indexes[$index]['settings'] ?? [];
    }

    public function search(string $index, EngineQuery $query): EngineResult
    {
        $this->reach();
        $settings = $this->indexes[$index]['settings'] ?? [];
        $fields = (array) ($settings['searchableAttributes'] ?? ['*']);
        $words = self::words($query->text);
        /** @var array<string, list<string>> $synonyms */
        $synonyms = (array) ($settings['synonyms'] ?? []);

        $hits = array_values(array_filter(
            $this->indexes[$index]['documents'] ?? [],
            static fn (array $document): bool => self::matches($document, $words, $fields, $synonyms) && self::passes($document, $query->filters),
        ));
        foreach (array_reverse($query->sort) as $rule) {
            [$field, $direction] = array_pad(explode(':', $rule), 2, 'asc');
            usort($hits, static function (array $a, array $b) use ($field, $direction): int {
                $x = data_get($a, $field);
                $y = data_get($b, $field);
                if ($x === null || $y === null) {
                    return ($x === null) <=> ($y === null); // a document without the field comes last, either way
                }

                return ($direction === 'desc' ? -1 : 1) * ($x <=> $y);
            });
        }

        $page = array_slice($hits, $query->offset, $query->limit);

        [$facets, $stats] = self::tally($hits, $query->facets);

        return new EngineResult(
            array_map(static fn (array $document): array => array_intersect_key($document, array_flip($query->fields)), $page),
            count($hits),
            0,
            $facets,
            $stats,
        );
    }

    public function searchMany(string $index, array $queries): array
    {
        return array_map(fn (EngineQuery $query): EngineResult => $this->search($index, $query), $queries);
    }

    /**
     * Counts as Meilisearch gives them: each value of a list counts, yes and no are "true" and
     * "false", a field no document has is an empty list, and numbers also give their range.
     *
     * @param  list<array<string, mixed>>  $hits
     * @param  list<string>  $fields
     * @return array{0: array<string, array<string, int>>, 1: array<string, array{min: int|float, max: int|float}>}
     */
    private static function tally(array $hits, array $fields): array
    {
        $facets = [];
        $stats = [];
        foreach ($fields as $field) {
            $facets[$field] = [];
            $numbers = [];
            foreach ($hits as $document) {
                $own = data_get($document, $field);
                foreach (is_array($own) ? $own : [$own] as $value) {
                    if ($value === null || ! is_scalar($value)) {
                        continue;
                    }
                    if (is_int($value) || is_float($value)) {
                        $numbers[] = $value;
                    }
                    $name = is_bool($value) ? ($value ? 'true' : 'false') : (string) $value;
                    $facets[$field][$name] = ($facets[$field][$name] ?? 0) + 1;
                }
            }
            if ($numbers !== []) {
                $stats[$field] = ['min' => min($numbers), 'max' => max($numbers)];
            }
        }

        return [$facets, $stats];
    }

    /**
     * @param  array<string, mixed>  $document
     * @param  list<string>  $words
     * @param  array<int|string, mixed>  $fields
     * @param  array<string, list<string>>  $synonyms  word => its synonyms (a synonym may be several words)
     */
    private static function matches(array $document, array $words, array $fields, array $synonyms): bool
    {
        if ($words === []) {
            return true;
        }
        $text = $fields === ['*']
            ? implode(' ', array_filter($document, is_string(...)))
            : implode(' ', array_map(static fn (mixed $field): string => (string) (is_string($document[(string) $field] ?? null) ? $document[(string) $field] : ''), $fields));
        $own = self::words($text);
        $last = count($words) - 1;

        $phrase = ' '.implode(' ', $own).' ';

        foreach ($words as $i => $word) {
            $found = in_array($word, $own, true)
                || ($i === $last && array_filter($own, static fn (string $w): bool => str_starts_with($w, $word)) !== [])
                || array_filter($synonyms[$word] ?? [], static fn (string $s): bool => str_contains($phrase, ' '.implode(' ', self::words($s)).' ')) !== [];
            if (! $found) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $document
     * @param  list<array{0: string, 1: string, 2: mixed}>  $filters
     */
    private static function passes(array $document, array $filters): bool
    {
        foreach ($filters as [$field, $op, $value]) {
            $own = data_get($document, $field);
            $ok = match ($op) {
                '=' => is_array($own) ? in_array($value, $own, true) : $own === $value,
                'in' => is_array($own) ? array_intersect($own, (array) $value) !== [] : in_array($own, (array) $value, true),
                '>=' => is_numeric($own) && $own >= $value,
                '<=' => is_numeric($own) && $own <= $value,
                default => false,
            };
            if (! $ok) {
                return false;
            }
        }

        return true;
    }

    /** @return list<string> */
    private static function words(string $text): array
    {
        return array_values(array_filter(preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($text)) ?: [], static fn (string $w): bool => $w !== ''));
    }

    private function reach(): void
    {
        if ($this->down) {
            throw new SearchUnavailable('Search engine not reachable (test)');
        }
    }

    private function write(string $operation, string $index): void
    {
        $this->reach();
        $this->log[] = "{$operation} {$index}";
    }
}
