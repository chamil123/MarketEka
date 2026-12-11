<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Alerts (K-1-05, PLT-05)
|--------------------------------------------------------------------------
|
| Something that needs a person now (a backup that failed, jobs failing) is logged as critical and
| sent by email to the people on call (App\Shared\Monitoring\Alerts). The same alert is sent at most
| once in `repeat_minutes`; the log keeps every one. `monitor:check` runs every 15 minutes.
|
| Error tracking (Sentry or the like) and the uptime service that calls /up are chosen with the
| hosting (K-1-03); /up answers 500 when the database or the cache does not answer.
|
*/

return [
    // Who hears of an alert: comma-separated email addresses. Empty: the log only.
    'emails' => array_values(array_filter(array_map('trim', explode(',', (string) env('ALERT_EMAILS', ''))))),

    // The same alert again only after this many minutes.
    'repeat_minutes' => (int) env('ALERT_REPEAT_MINUTES', 60),

    'checks' => [
        // The nightly backup runs at 02:00 in Sri Lanka; a day and two hours without one is late.
        'backup_max_age_hours' => (int) env('ALERT_BACKUP_MAX_AGE_HOURS', 26),
        // Background jobs that failed in the last hour, from this many.
        'failed_jobs_per_hour' => (int) env('ALERT_FAILED_JOBS_PER_HOUR', 10),
    ],
];
