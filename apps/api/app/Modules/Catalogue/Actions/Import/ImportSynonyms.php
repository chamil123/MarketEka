<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Actions\Import;

use App\Modules\Catalogue\Contracts\MarketData;
use App\Modules\Catalogue\Contracts\SynonymScope;
use App\Modules\Catalogue\Models\SearchSynonym;
use App\Shared\I18n\Text;
use RuntimeException;

/**
 * Loads the search synonyms' first lists from data/catalogue/out/synonyms.json (K-3-04).
 * Idempotent: a group is matched by its term; one that left the pack is retired, not deleted.
 */
final class ImportSynonyms
{
    public function __invoke(string $synonymsJson, MarketData $market): ImportResult
    {
        $pack = json_decode((string) file_get_contents($synonymsJson), true, flags: JSON_THROW_ON_ERROR);
        if (! is_array($pack) || ! isset($pack['synonyms']) || ! is_array($pack['synonyms'])) {
            throw new RuntimeException("{$synonymsJson} has no synonyms");
        }

        $result = new ImportResult('search_synonyms');
        /** @var array<string, SearchSynonym> $existing */
        $existing = SearchSynonym::query()->where('market_id', $market->id)->get()->keyBy('term')->all();
        $seen = [];

        foreach ($pack['synonyms'] as $row) {
            $term = Text::normalize((string) ($row['term'] ?? ''), singleLine: true);
            $scope = SynonymScope::tryFrom((string) ($row['scope'] ?? ''));
            $equivalents = array_values(array_filter(array_map(
                static fn (mixed $word): string => Text::normalize(is_string($word) ? $word : '', singleLine: true),
                (array) ($row['equivalents'] ?? []),
            ), static fn (string $word): bool => $word !== ''));
            if ($term === '' || $scope === null || $equivalents === []) {
                throw new RuntimeException("{$synonymsJson}: a synonym group needs a term, a scope and equivalents");
            }

            $model = $existing[$term] ?? new SearchSynonym(['market_id' => $market->id, 'term' => $term]);
            $model->fill(['equivalents' => $equivalents, 'scope' => $scope->value, 'status' => 'active']);
            $wasCreated = ! $model->exists;
            $wasChanged = $model->isDirty();
            $model->save();
            $result->count($wasCreated, $wasChanged);
            $seen[$term] = true;
        }

        foreach ($existing as $term => $model) {
            if (! isset($seen[$term]) && $model->status !== 'retired') {
                $model->update(['status' => 'retired']);
                $result->retired++;
            }
        }

        return $result;
    }
}
