<?php

declare(strict_types=1);

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Monthly partitions of the audit log, kept three months ahead (11 §13).
Schedule::command('audit:partitions')->monthlyOn(1, '01:00');

// The retention job (K-4-19): every period of config/retention.php, at 02:30 in Sri Lanka, with a
// summary in the audit log. It also erases closed accounts and deletes expired data copies (K-4-18).
Schedule::command('retention:run')->dailyAt('21:00')->withoutOverlapping();

// The nightly backup (K-1-06): at 02:00 in Sri Lanka, before the retention job, encrypted to the
// backup disk. A failure exits non-zero, for the scheduler's alert.
Schedule::command('backup:run')->dailyAt('20:30')->withoutOverlapping();

// What can go wrong quietly (K-1-05): a late or missing backup, jobs failing. Alerts the people on call.
Schedule::command('monitor:check')->everyFifteenMinutes()->withoutOverlapping();
