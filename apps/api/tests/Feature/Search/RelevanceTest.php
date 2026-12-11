<?php

declare(strict_types=1);

use App\Modules\Search\Actions\RebuildIndex;
use App\Modules\Search\Contracts\ListingSearch;
use App\Modules\Search\Contracts\SearchQuery;
use App\Modules\Search\Engine\MeilisearchEngine;
use App\Modules\Search\Engine\SearchEngine;
use Tests\Support\Relevance\QuerySet;
use Tests\Support\Relevance\RelevanceAds;

/**
 * The relevance test set (K-3-05, SRC-01; 15 Phase 3 "a relevance test set of at least 200
 * queries across scripts, run on every change"): 2,000 ads in English, Sinhala, Tamil and
 * romanised spelling, 240 queries in nine sets, through the whole pipeline (documents, romanised
 * key, synonym dictionary, place aliases, Meilisearch's typo tolerance).
 *
 *   found  a relevant ad is among the first 10
 *   P@10   the share of the first 10 that is relevant, out of as many as there are relevant ads
 *          (a query with 4 relevant ads scores 1 when all 4 come first)
 *
 * It needs a real Meilisearch (MEILISEARCH_TEST_HOST, MEILISEARCH_TEST_KEY): `composer relevance`.
 * A table of every query is written to storage/logs/relevance.md.
 */
const RELEVANCE_FOUND_MIN = 0.95;
const RELEVANCE_SET_FOUND_MIN = 0.90;
const RELEVANCE_P10_MIN = 0.85;

beforeEach(function (): void {
    $host = env('MEILISEARCH_TEST_HOST');
    if (! is_string($host) || $host === '') {
        $this->markTestSkipped('Set MEILISEARCH_TEST_HOST to run the relevance test set against a real Meilisearch.');
    }
    config(['search.engine' => 'meilisearch', 'search.prefix' => 'r'.bin2hex(random_bytes(4)).'_']);
    $key = env('MEILISEARCH_TEST_KEY');
    app()->instance(SearchEngine::class, new MeilisearchEngine($host, is_string($key) ? $key : null));
});

afterEach(function (): void {
    $engine = app(SearchEngine::class);
    if ($engine instanceof MeilisearchEngine) {
        foreach ($engine->indexes((string) config('search.prefix')) as $index) {
            $engine->drop($index);
        }
    }
});

it('finds relevant ads for at least 95% of 240 queries in every script', function (): void {
    $ads = (new RelevanceAds)->create();
    app(RebuildIndex::class)->run();
    $search = app(ListingSearch::class);

    $rows = [];
    $empty = [];
    foreach (QuerySet::all() as [$set, $text, $want]) {
        $relevant = count(array_filter($ads, static fn (array $ad): bool => QuerySet::relevant($ad, $want)));
        if ($relevant === 0) {
            $empty[] = $text;

            continue;
        }
        $hits = $search->search(new SearchQuery($text, perPage: 10))->publicIds;
        $good = count(array_filter($hits, static fn (string $id): bool => isset($ads[$id]) && QuerySet::relevant($ads[$id], $want)));
        $rows[] = ['set' => $set, 'text' => $text, 'hits' => count($hits), 'good' => $good, 'found' => $good > 0 ? 1 : 0, 'p10' => $good / min(10, $relevant)];
    }
    expect($empty)->toBe([], 'Queries with no relevant ad among the generated ones');
    expect(count($rows))->toBeGreaterThanOrEqual(200);

    $mean = static fn (array $values): float => $values === [] ? 0.0 : array_sum($values) / count($values);
    $sets = [];
    foreach (QuerySet::SETS as $set) {
        $of = array_values(array_filter($rows, static fn (array $row): bool => $row['set'] === $set));
        $sets[$set] = ['n' => count($of), 'found' => $mean(array_column($of, 'found')), 'p10' => $mean(array_column($of, 'p10'))];
    }
    $found = $mean(array_column($rows, 'found'));
    $p10 = $mean(array_column($rows, 'p10'));

    $pc = static fn (float $v): string => number_format($v * 100, 0).'%';
    $report = "# Relevance test set\n\n".count($rows).' queries, '.count($ads)." ads. Found {$pc($found)}, P@10 {$pc($p10)}.\n\n| Set | Queries | Found | P@10 |\n|---|---|---|---|\n";
    foreach ($sets as $set => $s) {
        $report .= "| {$set} | {$s['n']} | {$pc($s['found'])} | {$pc($s['p10'])} |\n";
    }
    $report .= "\n| Set | Query | Hits | Relevant in the first 10 | P@10 |\n|---|---|---|---|---|\n";
    foreach ($rows as $row) {
        $report .= "| {$row['set']} | {$row['text']} | {$row['hits']} | {$row['good']} | {$pc($row['p10'])} |\n";
    }
    file_put_contents(storage_path('logs/relevance.md'), $report);

    $missed = array_column(array_filter($rows, static fn (array $row): bool => $row['found'] === 0), 'text');
    expect($found)->toBeGreaterThanOrEqual(RELEVANCE_FOUND_MIN, 'Found '.$pc($found).'; missed: '.implode(' · ', $missed))
        ->and($p10)->toBeGreaterThanOrEqual(RELEVANCE_P10_MIN, 'P@10 '.$pc($p10));
    foreach ($sets as $set => $s) {
        expect($s['found'])->toBeGreaterThanOrEqual(RELEVANCE_SET_FOUND_MIN, "Set {$set}: found {$pc($s['found'])}");
    }
})->group('relevance');
