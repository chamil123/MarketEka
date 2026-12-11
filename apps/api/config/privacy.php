<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| A member's own data: a copy of it, and closing the account (K-4-18, ACC-07)
|--------------------------------------------------------------------------
|
| 11 §3 and §13, 12 §3 ("Access and erasure: self-service export and deletion, tracked with a
| due date").
|
| answer_days   A request must be answered within a month of being received (PDPA Part II [O]):
|               its due date in the back office's tracker.
| export.disk   The copies are ZIPs on a private disk, never a public one.
|
| How long things are kept lives in config/retention.php (K-4-19), with every other period:
| `data_copies` (a copy's file), `closed_accounts` (from closing to erasure), `banned_numbers`
| (a banned account's hashed numbers) and `data_requests` (the request's row).
*/

return [
    'answer_days' => 30,

    'export' => [
        'disk' => env('PRIVACY_DISK', 'local'),
    ],
];
