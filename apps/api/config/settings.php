<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Settings: runtime configuration (ADM-09, 11 §13)
|--------------------------------------------------------------------------
|
| key => type, default and limits. Administrators change them in the back office, audited.
|
|   integer     a whole number between `min` and `max`
|   boolean     yes or no
|   trilingual  text in English, Sinhala and Tamil, all three or none (`max` characters each)
|   email       an email address, or none (`max` characters)
|
| `public` settings are sent to the website in GET /api/v1/meta. Labels and help are in
| lang/{en,si,ta}/settings.php. Code asks App\Shared\Settings\Settings::get().
*/

return [
    // A notice at the top of every page of the website: maintenance, a scam warning.
    'site_notice' => ['type' => 'trilingual', 'default' => null, 'max' => 200, 'public' => true],

    // Staff are alerted when more sign-in codes than this go out in an hour (SMS pumping, 12 §1.3).
    'otp_alert_per_hour' => ['type' => 'integer', 'default' => 500, 'min' => 1, 'max' => 1_000_000],

    // The deepest results page anyone can open (12 §1.5: deters scraping).
    'search_max_page' => ['type' => 'integer', 'default' => 50, 'min' => 1, 'max' => 1000],

    // The usual review time sellers are told before posting (09 §5.5), in minutes, until a week
    // has enough decisions to measure it (Listings' ReviewTimes). 08 O4: under 30 minutes.
    'review_minutes' => ['type' => 'integer', 'default' => 30, 'min' => 5, 'max' => 2880],

    // The address the help centre gives for questions the report buttons do not cover (K-4-21).
    // None until the owner sets one: the help centre then names only the report buttons.
    'contact_email' => ['type' => 'email', 'default' => null, 'max' => 120, 'public' => true],

    // The oldest app build that still works with the API (K-4-24): an app with a lower build number
    // asks its user to update. 0: no minimum. A build number, not "1.2.3": the apps' stores count
    // builds as whole numbers (Android's versionCode, iOS's build) [A].
    'min_app_build' => ['type' => 'integer', 'default' => 0, 'min' => 0, 'max' => 1_000_000_000, 'public' => true],
];
