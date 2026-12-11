<?php

declare(strict_types=1);

namespace App\Modules\Search\Actions;

use App\Modules\Catalogue\Contracts\Markets;
use App\Modules\Search\Models\SearchQueryCount;
use App\Shared\I18n\Text;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Counts what buyers search for, per day (K-3-09), and gives back the popular searches that
 * start with what a buyer is typing.
 *
 * Only counts, never who searched. Words are not recorded when they could be personal or useless
 * to others: a run of 5 digits or more (a phone or identity number), an email, a link, more than
 * `search.suggest.words_max` words or `text_max` letters. A search is offered back only once
 * `min_found` different searchers found ads with it in the last `days` days: a rare search, which
 * could name someone, is never shown to anyone else, and one person repeating a search cannot put
 * words into everyone's suggestions (security review, 9 Dec 2026). A searcher is told apart by a
 * keyed hash kept in the cache until the day ends, never stored with the counts.
 */
final class QueryLog
{
    public function __construct(private readonly Markets $markets) {}

    /**
     * Counts one search of these words (the first page of a search, by the API).
     *
     * @param  string  $searcher  who searched, as the caller tells them apart (an address, "website"); only hashed, never stored
     */
    public function record(string $words, bool $found, string $searcher): void
    {
        $text = mb_strtolower(Text::normalize($words, singleLine: true));
        $key = SearchKey::of($text);
        if ($key === '' || ! self::recordable($text)) {
            return;
        }
        $now = now();
        $key = mb_substr($key, 0, 100);
        // A new searcher today for these words, among those that found ads.
        $newSearcher = $found && Cache::add(
            'search-found-by:'.hash_hmac('sha256', $now->toDateString().'|'.$key.'|'.$searcher, (string) config('app.key')),
            true,
            $now->copy()->endOfDay()->addMinute(),
        );

        DB::table('search_query_counts')->upsert(
            [[
                'market_id' => $this->markets->default()->id, 'day' => $now->toDateString(), 'query_key' => $key,
                'text' => $text, 'script' => Text::script($text)->value, 'searches' => 1, 'found' => $found ? 1 : 0, 'found_by' => $newSearcher ? 1 : 0,
                'created_at' => $now, 'updated_at' => $now,
            ]],
            ['market_id', 'day', 'query_key'],
            [
                'searches' => DB::raw('search_query_counts.searches + 1'),
                'found' => DB::raw('search_query_counts.found + '.($found ? 1 : 0)),
                'found_by' => DB::raw('search_query_counts.found_by + '.($newSearcher ? 1 : 0)),
                // The latest spelling and time: Laravel writes the inserted value for each database.
                'text',
                'updated_at',
            ],
        );
    }

    /**
     * The popular searches whose words start with these (in the search key), most found first.
     *
     * @return list<string>
     */
    public function popular(string $typed, int $limit): array
    {
        $prefix = SearchKey::of($typed);
        if ($prefix === '' || $limit < 1) {
            return [];
        }

        return SearchQueryCount::query()
            ->where('market_id', $this->markets->default()->id)
            ->where('day', '>=', now()->subDays((int) config('search.suggest.days'))->toDateString())
            ->where('query_key', 'like', addcslashes($prefix, '%_\\').'%')
            ->groupBy('query_key')
            ->havingRaw('SUM(found_by) >= ?', [(int) config('search.suggest.min_found')])
            ->orderByRaw('SUM(found) DESC')
            ->orderBy('query_key')
            ->limit($limit)
            ->selectRaw('query_key, MAX(text) AS text')
            ->pluck('text')
            ->map(strval(...))
            ->values()
            ->all();
    }

    private static function recordable(string $text): bool
    {
        $words = array_filter(explode(' ', $text));

        return Text::length($text) <= (int) config('search.suggest.text_max')
            && count($words) <= (int) config('search.suggest.words_max')
            && preg_match('/\d{5,}|@|https?:|www\.|\.(com|lk|net|org)\b/iu', str_replace([' ', '-'], '', $text)) !== 1;
    }
}
