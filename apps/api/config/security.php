<?php

declare(strict_types=1);

/*
| Bot check before costly or abusable actions, such as sending a one-time code (10 §11, 12 §1.3):
| Cloudflare Turnstile, free and unlimited [V]. `none` turns it off for local work and tests only;
| in production it is always Turnstile, whatever this says.
*/

return [
    'bot_check' => env('BOT_CHECK', 'turnstile'),

    'turnstile' => [
        'secret' => env('TURNSTILE_SECRET'),
        // The public key the website's widget uses.
        'site_key' => env('TURNSTILE_SITE_KEY'),
        'verify_url' => 'https://challenges.cloudflare.com/turnstile/v0/siteverify',
    ],
];
