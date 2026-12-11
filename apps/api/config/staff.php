<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Back office: staff sign-in and sessions
|--------------------------------------------------------------------------
|
| Source: 10-technical-architecture.md §11 and §14, 12-security-privacy-and-trust.md
| (staff: password plus TOTP, separate login, 30 minutes idle, optional IP allow-list).
|
| The back office has its own session cookie and CSRF cookie, so that a member's session on
| the public site and a staff session never share a cookie, and script on the public site
| cannot read the staff CSRF token.
*/

return [

    // Where the back office is served. Production: its own subdomain (10 §14), for example
    // STAFF_DOMAIN=admin.marketeka.com with STAFF_PATH=staff. Null domain = any host (local, tests).
    'domain' => env('STAFF_DOMAIN'),
    'path' => env('STAFF_PATH', 'staff'),

    'session' => [
        'cookie' => env('STAFF_SESSION_COOKIE', 'marketeka_staff'),
        'xsrf_cookie' => 'marketeka_staff_xsrf',
        // Signed out after this many minutes without a request (12: 30 minutes idle for staff).
        'idle_minutes' => (int) env('STAFF_IDLE_MINUTES', 30),
        // Null = the cookie is sent only to the host that set it, never to the public site.
        'domain' => env('STAFF_SESSION_DOMAIN'),
        'secure' => env('STAFF_SESSION_SECURE_COOKIE', env('SESSION_SECURE_COOKIE', env('APP_ENV') === 'production')),
        'same_site' => 'strict',
    ],

    'sign_in' => [
        // A password check that passed must be followed by the TOTP code within this time.
        'pending_minutes' => 5,
        // Wrong passwords and codes allowed: config/limits.php (staff_sign_in, staff_code).
    ],

    'totp' => [
        // Shown by the authenticator app next to the code.
        'issuer' => env('STAFF_TOTP_ISSUER', 'Marketeka'),
        // Codes from this many 30-second steps before or after now are accepted (clock drift).
        'window' => 1,
    ],

    // Optional IP allow-list (comma-separated addresses or CIDR ranges). Empty = no restriction.
    'allowed_ips' => array_values(array_filter(array_map('trim', explode(',', (string) env('STAFF_ALLOWED_IPS', ''))))),

];
