<?php

declare(strict_types=1);

namespace App\Modules\Search\Http;

use App\Modules\Catalogue\Contracts\CategorySuggestion;
use App\Modules\Catalogue\Contracts\CategorySuggestions;
use App\Modules\Search\Actions\QueryLog;
use App\Modules\Search\Actions\SearchKey;
use App\Shared\I18n\Locale;

/**
 * Suggestions as the buyer types (K-3-09, SRC-16): first what the catalogue names (categories,
 * and the brands and models of their forms: "axio" is Toyota Axio in Vehicles › Cars, the same
 * matcher as posting's step 1), then the popular searches that start with the words. A popular
 * search that says the same as a catalogue suggestion is left out.
 *
 * Each suggestion says where it leads: words, a category and the filters it chooses.
 *
 * @phpstan-type Target array{q: string|null, category: string|null, filters: array<string, string>}
 * @phpstan-type Suggestion array{kind: SuggestionKind, label: string, context: list<string>, target: Target}
 */
final class Suggestions
{
    /** Fewest letters before anything is suggested (the catalogue matcher's own minimum). */
    public const int MIN_LENGTH = 2;

    public function __construct(
        private readonly CategorySuggestions $catalogue,
        private readonly QueryLog $log,
    ) {}

    /**
     * @return list<Suggestion>
     */
    public function for(string $typed, Locale $locale): array
    {
        $limit = (int) config('search.suggest.limit');
        $suggestions = array_map(
            static fn (CategorySuggestion $found): array => self::fromCatalogue($found, $locale),
            $this->catalogue->suggest($typed, (int) config('search.suggest.catalogue')),
        );

        $said = array_map(static fn (array $s): string => SearchKey::of($s['label']), $suggestions);
        foreach ($this->log->popular($typed, $limit) as $words) {
            if (count($suggestions) >= $limit) {
                break;
            }
            if (! in_array(SearchKey::of($words), $said, true)) {
                $suggestions[] = ['kind' => SuggestionKind::Query, 'label' => $words, 'context' => [], 'target' => ['q' => $words, 'category' => null, 'filters' => []]];
            }
        }

        return $suggestions;
    }

    /**
     * A catalogue suggestion: an item ("Toyota Axio", in Vehicles › Cars) with its filters chosen,
     * or a category ("Cars", in Vehicles).
     *
     * @return Suggestion
     */
    public static function fromCatalogue(CategorySuggestion $found, Locale $locale): array
    {
        $path = $found->pathIn($locale);
        $filters = [];
        $names = [];
        foreach ($found->presets as $preset) {
            $filters[$preset['key']] = $preset['value'];
            $names[] = $preset['labels'][$locale->value] ?? $preset['labels'][Locale::fallback()->value] ?? $preset['value'];
        }

        return $names === []
            ? ['kind' => SuggestionKind::Category, 'label' => (string) end($path), 'context' => array_slice($path, 0, -1), 'target' => ['q' => null, 'category' => $found->slug, 'filters' => []]]
            : ['kind' => SuggestionKind::Item, 'label' => implode(' ', $names), 'context' => $path, 'target' => ['q' => null, 'category' => $found->slug, 'filters' => $filters]];
    }
}
