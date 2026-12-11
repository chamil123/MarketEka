<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Ads' lifecycle (K-2-15, FR-L6, BR3)
|--------------------------------------------------------------------------
|
| An ad runs for its category's lifetime (categories.ad_lifetime_days: 60, rentals 30) and is
| renewed free once it ends. Its seller is reminded before it ends, this many days before, the
| larger first (FR-L6: 5 days and 1 day).
*/

return [
    'reminder_days' => [5, 1],

    // The website's XML sitemaps of ads (K-3-16): ads per file. Each is listed in three languages,
    // so a file holds three times as many addresses, under the 50,000 a sitemap may hold.
    'sitemap' => ['ads_per_file' => 10_000],

    // The quality score (K-3-08, 0-100): points for each part, summing to 100 [A]. Search ranks by
    // it after text relevance and freshness. After a change: php artisan listings:quality, then
    // php artisan search:rebuild.
    // Sellers' figures (K-4-16, K-4-17): counts wait in `buffer` and are written to the daily rows
    // every minute. redis: Valkey or Redis, the connection `redis_connection` (production);
    // direct: written as they come (development, tests). My ads shows views of the last
    // `days_shown` days.
    'stats' => [
        'buffer' => env('STATS_BUFFER', 'direct'),
        'redis_connection' => env('STATS_REDIS_CONNECTION', 'default'),
        'key' => 'marketeka:ad-stats',
        'days_shown' => 7,
    ],

    'quality' => [
        'photos' => 40, 'photos_full' => 5,                  // full points from 5 photos
        'fields' => 35,                                       // share of the public fields filled
        'description' => 15, 'description_full' => 300,       // full points from 300 characters
        'price' => 10,                                        // a price is stated
    ],
];
