<?php

declare(strict_types=1);

// Settings (config/settings.php), as the back office shows them.
return [
    'site_notice' => [
        'label' => 'Site notice',
        'help' => 'Shown at the top of every page of the website, such as planned maintenance or a scam warning. Empty: no notice.',
    ],
    'otp_alert_per_hour' => [
        'label' => 'Sign-in code alert (per hour)',
        'help' => 'Staff are alerted when more sign-in codes than this go out in an hour.',
    ],
    'search_max_page' => [
        'label' => 'Deepest results page',
        'help' => 'Nobody can open a results page beyond this one. It slows down copying of the site.',
    ],
    'review_minutes' => [
        'label' => 'Usual review time (minutes)',
        'help' => 'Shown to sellers before they post, until a week of reviews gives the measured time.',
    ],
    'contact_email' => [
        'label' => 'Contact address',
        'help' => 'The email address the help centre gives for questions that the report buttons do not cover. Empty: the help centre names only the report buttons.',
    ],
    'min_app_build' => [
        'label' => 'Oldest app build allowed',
        'help' => 'Apps with a lower build number ask their users to update before going on. 0: no minimum. Raise it only after the new build is in both app stores.',
    ],
];
