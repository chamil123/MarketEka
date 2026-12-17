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

    // Business ads that run again by themselves when they end (K-5-07, BIZ-09): at most `max`
    // times in a row, counted again each time the seller sets it on [A]. Drafts sent for review at
    // a time the seller chose (LST-11): from `min_minutes` ahead to `max_days` ahead [A]; due ones
    // are sent every minute by `listings:submit-scheduled`.
    'auto_renew' => ['max' => 12],
    'schedule' => ['min_minutes' => 10, 'max_days' => 30],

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
        // The analytics of a business (K-5-08): the most ads listed by views, the most "seen but
        // not contacted" ads, and the views that make an ad without contacts worth a look [A].
        'report_ads' => 50,
        'quiet_ads' => 20,
        'quiet_min_views' => 10,
    ],

    // The map on an ad page (D28): the seller's pin is moved to the nearest point of a grid of
    // `grid` degrees (0.005°: about 550 m in Sri Lanka, so the shown point is within about 390 m
    // of the real one), and the page draws a circle of `radius_m` around it, which covers the
    // place. The field's help tells the seller "about 500 m" [A].
    'map' => [
        'grid' => 0.005,
        'radius_m' => 500,
    ],

    'quality' => [
        'photos' => 40, 'photos_full' => 5,                  // full points from 5 photos
        'fields' => 35,                                       // share of the public fields filled
        'description' => 15, 'description_full' => 300,       // full points from 300 characters
        'price' => 10,                                        // a price is stated
    ],
];
