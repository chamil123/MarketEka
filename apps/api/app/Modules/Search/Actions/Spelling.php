<?php

declare(strict_types=1);

namespace App\Modules\Search\Actions;

use App\Modules\Catalogue\Contracts\CategorySuggestions;
use App\Modules\Catalogue\Contracts\SearchSynonyms;
use App\Modules\Search\Contracts\ListingSearch;
use App\Modules\Search\Contracts\SearchQuery;
use App\Shared\I18n\Script;
use App\Shared\I18n\Text;
use Illuminate\Support\Facades\Cache;

/**
 * "Did you mean" (K-3-10, 09 §5.2). The engine already forgives one typo from 4 letters and two
 * from 8 (Q29), so a search that finds nothing has a word it could not place. This finds such
 * words and puts the nearest known word in their place:
 *
 *   - known words: the catalogue's category, brand and model names in the three languages with
 *     their other spellings (CategorySuggestions::terms()), and the synonym dictionary's words;
 *   - compared in the search key (K-3-03), so "ටොයෝටා" and "toyota" are one word;
 *   - a word is corrected only when, searched alone, it finds no ad at all: a rare but real
 *     word ("mint") is never changed into a common one ("mini"); numbers are never changed;
 *   - "nearest" is the fewest letter changes, at most 1 for a word of 3 letters, 2 up to 7, 3
 *     from 8, one more than the engine forgives [A];
 *   - the correction is written in the script the buyer typed, when the known word has a
 *     spelling in it.
 *
 * The known words in the search key are cached for a day under a fingerprint of the words
 * themselves, so a change to the catalogue or the dictionary is used at once. Keying them took
 * about 50 ms for 733 catalogue words [O], on every search that found nothing.
 */
final class Spelling
{
    /** Words of a query looked at; a longer query is left as it is. */
    private const int WORDS_MAX = 6;

    /** Raise when the search key (SearchKey) changes, so cached vocabularies are keyed again. */
    private const int VOCABULARY_VERSION = 1;

    public function __construct(
        private readonly ListingSearch $search,
        private readonly CategorySuggestions $catalogue,
        private readonly SearchSynonyms $synonyms,
    ) {}

    /**
     * The query's words with its unknown words corrected, or null when no word needs it or none
     * can be. The caller checks that the correction finds ads.
     */
    public function suggest(string $text): ?string
    {
        $words = array_values(array_filter(explode(' ', Text::normalize($text, singleLine: true)), static fn (string $w): bool => $w !== ''));
        if ($words === [] || count($words) > self::WORDS_MAX || $this->finds($text)) {
            return null;
        }

        $vocabulary = null;
        $changed = false;
        foreach ($words as $i => $word) {
            $key = SearchKey::of($word);
            // Numbers (a year, a model number) are never corrected.
            if (strlen($key) < 3 || preg_match('/\d/', $key) === 1 || $this->finds($word)) {
                continue;
            }
            $vocabulary ??= $this->vocabulary();
            if (isset($vocabulary[$key])) {
                continue; // a known word that no ad uses yet: nothing to correct
            }
            $typed = Text::script($word);
            $nearest = self::nearest($key, $vocabulary, $typed);
            if ($nearest !== null) {
                $words[$i] = self::spelling($vocabulary[$nearest], $typed);
                $changed = true;
            }
        }

        return $changed ? implode(' ', $words) : null;
    }

    /** The words find at least one ad, anywhere. */
    private function finds(string $text): bool
    {
        return $this->search->search(new SearchQuery($text, perPage: 1))->total > 0;
    }

    /**
     * Known words by their search key, each with its spellings.
     *
     * @return array<string, list<string>>
     */
    private function vocabulary(): array
    {
        $words = $this->catalogue->terms();
        foreach ($this->synonyms->active() as $group) {
            foreach ($group->words() as $phrase) {
                $words = [...$words, ...explode(' ', mb_strtolower($phrase))];
            }
        }

        /** @var array<string, list<string>> */
        return Cache::remember(
            'search:spelling:v'.self::VOCABULARY_VERSION.':'.hash('xxh128', implode("\n", $words)),
            now()->addDay(),
            static fn (): array => self::keyed($words),
        );
    }

    /**
     * @param  list<string>  $words
     * @return array<string, list<string>>
     */
    private static function keyed(array $words): array
    {
        $vocabulary = [];
        foreach ($words as $word) {
            $key = SearchKey::of($word);
            if ($key !== '' && ! str_contains($key, ' ') && preg_match('/\d/', $key) !== 1 && ! in_array($word, $vocabulary[$key] ?? [], true)) {
                $vocabulary[$key][] = $word;
            }
        }

        return $vocabulary;
    }

    /**
     * The known key with the fewest changes from this one, within the allowance; on a tie, one
     * with a spelling in the script the buyer typed, then one that starts with the same letter,
     * then the one closest in length.
     *
     * @param  array<string, list<string>>  $vocabulary
     */
    private static function nearest(string $key, array $vocabulary, Script $typed): ?string
    {
        $length = strlen($key);
        $allowed = $length <= 3 ? 1 : ($length < 8 ? 2 : 3);
        $best = null;
        $bestRank = null;
        foreach ($vocabulary as $candidate => $spellings) {
            $candidate = (string) $candidate;
            if (abs(strlen($candidate) - $length) > $allowed) {
                continue;
            }
            $distance = levenshtein($key, $candidate);
            if ($distance > $allowed) {
                continue;
            }
            $inScript = array_filter($spellings, static fn (string $s): bool => Text::script($s) === $typed) !== [];
            $rank = [$distance, $inScript ? 0 : 1, $candidate[0] === $key[0] ? 0 : 1, abs(strlen($candidate) - $length)];
            if ($bestRank === null || $rank < $bestRank) {
                [$best, $bestRank] = [$candidate, $rank];
            }
        }

        return $best;
    }

    /**
     * The spelling to show: one in the script the buyer typed, else one in Latin letters, else
     * the first.
     *
     * @param  list<string>  $spellings
     */
    private static function spelling(array $spellings, Script $typed): string
    {
        foreach ([$typed, Script::Latin] as $script) {
            foreach ($spellings as $spelling) {
                if (Text::script($spelling) === $script) {
                    return $spelling;
                }
            }
        }

        return $spellings[0];
    }
}
