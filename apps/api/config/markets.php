<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Markets
|--------------------------------------------------------------------------
|
| The market this installation serves. Rows live in the `markets` table
| (Catalogue module). One market at launch: Sri Lanka (10 §16).
*/

return [
    'default' => env('DEFAULT_MARKET', 'lk'),
];
