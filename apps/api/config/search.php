<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Search (K-3-01 to K-3-03, 10 §3.4 and §7)
|--------------------------------------------------------------------------
|
| Meilisearch Community Edition, chosen by the Phase 0 spike (Q29). MySQL stays the source of
| truth: the index is a copy of the live ads, rebuilt with `php artisan search:rebuild`.
|
|   engine   meilisearch; array (in memory: tests); null (search off, nothing is indexed)
|   prefix   put before every index name, so that several installations can share a server
|
| Changes reach the index through a queue of changed ads (search_index_queue), drained by a job
| after each change and by `search:sync` every minute. The lag is the age of the oldest change
| still waiting; past `alert_seconds` an alert is logged (critical), at most once in 15 minutes.
*/

return [
    // env() reads the word null as no value: SEARCH_ENGINE=null must still mean "search off", so
    // that searches come from the database, not from an engine that finds nothing (9 Dec 2026).
    'engine' => env('SEARCH_ENGINE') ?? 'null',

    'prefix' => env('SEARCH_INDEX_PREFIX', ''),

    'meilisearch' => [
        'host' => env('MEILISEARCH_HOST', 'http://127.0.0.1:7700'),
        'key' => env('MEILISEARCH_KEY'),
        // Seconds for one request, and for a write to be applied before it counts as failed.
        'timeout' => 5,
        'task_timeout' => 120,
        // Seconds to open the connection. The engine sits on the private network, where that takes
        // milliseconds; an engine that cannot be reached fails this fast, and buyers' searches go to
        // the database (K-3-13) instead of waiting (a refused connection takes 2 s on Windows).
        'connect_timeout' => 0.5,
    ],

    // Documents sent in one request during a rebuild; changed ads applied in one sync step.
    'rebuild_chunk' => 500,
    'sync_chunk' => 200,

    // The queue of the job that applies changes; empty uses the default queue.
    'queue' => env('SEARCH_QUEUE'),

    'lag' => [
        'alert_seconds' => 300,
    ],

    // The spike's result (Q29): one typo from 4 letters, two from 8 (Meilisearch's defaults are 5 and 9).
    'typos' => ['one' => 4, 'two' => 8],

    // A page of results, and how far a search can be paged (Meilisearch's maxTotalHits).
    'per_page' => 20,

    // Featured ads in the labelled row of the home page and a category's page (K-6-06) [A].
    'featured_row' => 8,
    'max_results' => 1000,

    // Facets (K-3-06): how many values of one filter are counted, the most frequent first.
    'facets' => ['max_values' => 300],

    // Suggestions as the buyer types (K-3-09). Popular searches come from the daily counts
    // (search_query_counts): offered once `min_found` different searchers found ads with them in
    // the last `days` days, each counted once a day (security review, 9 Dec 2026). The website's
    // server, which searches for every visitor, counts as one searcher [A]. Words longer than
    // `text_max` letters or `words_max` words are not counted.
    'suggest' => ['limit' => 8, 'catalogue' => 5, 'days' => 30, 'min_found' => 3, 'words_max' => 6, 'text_max' => 60],

    // Similar ads on an ad's page (K-3-12): how many, and how far a "similar price" reaches.
    'similar' => ['limit' => 6, 'price_band' => 0.3],

    // A seller's profile (K-2-13): their live ads, `per_page` a page. Search engines may index it
    // from `index_from` live ads, as a place or category page (12 §3.3) [A].
    'seller' => ['per_page' => 24, 'index_from' => 5],

    // A member's saved ads (K-4-11): at most `max` [A], and `per_page` a page of their list.
    // Price-drop alerts (K-5-16): a member is told when a saved ad costs less than the lowest
    // price they know. A drop under `min_percent` of that price is not told [A]; one alert per
    // saved ad in `every_hours` hours [A]. `on` false stops them all.
    'favourites' => [
        'max' => 500,
        'per_page' => 24,
        'price_alerts' => ['on' => (bool) env('PRICE_DROP_ALERTS', true), 'min_percent' => 1, 'every_hours' => 24],
    ],

    // Radius search (K-5-14, SRC-08): the distances in kilometres a buyer may choose around a town [A].
    'radius' => ['choices' => [5, 10, 25, 50]],

    // Recently viewed ads (K-4-15; 11 §6): at most `max` a member, each kept for the period
    // `recently_viewed` of config/retention.php (K-4-19). A guest's stay on their device, with the
    // same bounds (the website's lib/member/recent.ts).
    'recently_viewed' => ['max' => 50],

    // Saved searches (K-4-12): at most `max` a member [A]. Their digest runs daily at `alert_at`
    // (UTC; 07:00 in Sri Lanka) and names up to `alert_ads` of the new ads; a search told in the
    // last `alert_hours` hours waits for the next run, so a member hears once a day at most.
    'saved' => ['max' => 20, 'alert_at' => '01:30', 'alert_ads' => 5, 'alert_hours' => 20],

    // When the engine cannot answer, results pages and similar ads come from the database, with
    // "search is limited" (K-3-13); the engine is asked again after `retry_seconds`. With search
    // off (engine null), every search is a database one. `enabled` false: an engine failure is a 503.
    'fallback' => ['enabled' => (bool) env('SEARCH_FALLBACK', true), 'retry_seconds' => 30],

    // How much of a description is searched, in characters of its key.
    'description_chars' => 2000,
];
