<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| The public website's caches (K-3-18, 10 §6)
|--------------------------------------------------------------------------
|
| Guest pages are kept at the edge (Cloudflare) for minutes and by each website server for about a
| minute. When an ad changes (approved, edited, sold, paused, removed, held, deleted), its pages
| must not wait for that: the API tells every website server to forget the ad (`hooks`, signed
| with `hook_secret`), then asks the edge to drop its pages in the three languages.
|
|   url     the public address of the website, as the edge caches its pages
|   hooks   each website server's /hooks/cache, comma-separated; empty: none is told
|   edge    none, or cloudflare (purge by URL, with a token allowed to purge the zone)
*/

return [
    'url' => rtrim(explode(',', (string) env('FRONTEND_URL', 'http://localhost:3000'))[0], '/'),

    'hooks' => array_values(array_filter(array_map('trim', explode(',', (string) env('WEBSITE_HOOK_URLS', ''))))),
    'hook_secret' => env('WEBSITE_HOOK_SECRET'),
    'hook_timeout' => 3,

    'edge' => env('EDGE_CACHE', 'none'),
    'cloudflare' => [
        'zone' => env('CLOUDFLARE_ZONE_ID'),
        'token' => env('CLOUDFLARE_API_TOKEN'),
        // Addresses per purge request: the limit of Cloudflare's smaller plans [NV].
        'urls_per_purge' => 30,
    ],

    // Ads per request to a website server.
    'ads_per_hook' => 100,
];
