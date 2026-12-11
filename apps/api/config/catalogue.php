<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Catalogue seed data
|--------------------------------------------------------------------------
|
| The repository's data/ folder (catalogue, locations, policy packs, each
| built and checked by its own build.py). `php artisan catalogue:import`
| reads from here unless --data is given.
*/

return [
    'seed_path' => env('CATALOGUE_SEED_PATH', base_path('../../data')),

    // The price page (K-2-23): a new price, or a change to one, is published this many days
    // before it applies (08 BR9). A promise to members: lengthen it, never shorten it.
    'price_notice_days' => 30,
];
