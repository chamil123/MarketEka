<?php

declare(strict_types=1);

use App\Modules\Notifications\Channels\ArrayDriver;
use App\Shared\Monitoring\Alerts;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Monitoring (K-1-05): alerts to the people on call (a critical log line every time, an email at
 * most once an hour per kind), `monitor:check` for what goes wrong quietly, and /up that fails when
 * the database or the cache does not answer.
 */
beforeEach(function (): void {
    config(['monitoring.emails' => ['oncall@example.com', 'owner@example.com'], 'monitoring.repeat_minutes' => 60]);
    Storage::fake('backups');
    config(['backup.disk' => 'backups']);
    ArrayDriver::reset();
});

/** A backup's manifest on the backup disk, made `$hoursAgo` hours ago. */
function backupMadeHoursAgo(float $hoursAgo): void
{
    $at = CarbonImmutable::now('UTC')->subMinutes((int) round($hoursAgo * 60));
    $name = 'marketeka-'.$at->format('Ymd-His');
    Storage::disk('backups')->put("backups/{$name}.json", (string) json_encode([
        'file' => "{$name}.sqlite.gz.enc", 'created_at' => $at->toIso8601String(), 'bytes' => 10,
        'sha256' => str_repeat('0', 64), 'engine' => 'sqlite', 'last_migration' => null, 'tables' => [],
    ]));
}

it('emails each person on call once per kind of alert in the period, and logs every one', function (): void {
    Log::spy();
    $alerts = app(Alerts::class);

    expect($alerts->raise('backup_failed', 'The nightly backup failed: disk full'))->toBeTrue();
    expect(collect(ArrayDriver::$sent)->pluck('destination')->all())->toBe(['oncall@example.com', 'owner@example.com'])
        ->and(ArrayDriver::$sent[0]['channel'])->toBe('email')
        ->and(ArrayDriver::$sent[0]['text'])->toContain('backup_failed')->toContain('disk full')->toContain('60 minutes');

    // The same kind again within the hour: logged, not emailed. Another kind is emailed.
    ArrayDriver::$sent = [];
    expect($alerts->raise('backup_failed', 'The nightly backup failed again'))->toBeFalse()
        ->and(ArrayDriver::$sent)->toBe([]);
    expect($alerts->raise('jobs_failing', '12 background jobs failed in the last hour.'))->toBeTrue()
        ->and(ArrayDriver::$sent)->toHaveCount(2);

    // After the hour, the first kind is emailed again.
    ArrayDriver::$sent = [];
    $this->travel(61)->minutes();
    expect($alerts->raise('backup_failed', 'The nightly backup failed a third time'))->toBeTrue()
        ->and(ArrayDriver::$sent)->toHaveCount(2);

    Log::shouldHaveReceived('critical')->times(4);
});

it('only logs when no one is on the list', function (): void {
    config(['monitoring.emails' => []]);
    Log::spy();

    expect(app(Alerts::class)->raise('backup_failed', 'The nightly backup failed'))->toBeFalse()
        ->and(ArrayDriver::$sent)->toBe([]);
    Log::shouldHaveReceived('critical')->once();
});

it('raises an alert when the nightly backup fails', function (): void {
    config(['backup.key' => null]);

    expect(Artisan::call('backup:run'))->toBe(1)
        ->and(collect(ArrayDriver::$sent)->pluck('destination')->all())->toBe(['oncall@example.com', 'owner@example.com'])
        ->and(ArrayDriver::$sent[0]['text'])->toContain('backup_failed')->toContain('The nightly backup failed');
});

it('checks that the newest backup is recent', function (): void {
    // None at all.
    expect(Artisan::call('monitor:check'))->toBe(1)
        ->and(ArrayDriver::$sent[0]['text'])->toContain('backup_missing');

    // One from last night: fine.
    ArrayDriver::reset();
    Cache::flush();
    backupMadeHoursAgo(30);
    backupMadeHoursAgo(5);
    expect(Artisan::call('monitor:check'))->toBe(0)
        ->and(ArrayDriver::$sent)->toBe([]);

    // A night was missed: the newest is more than 26 hours old.
    Storage::fake('backups');
    backupMadeHoursAgo(27.5);
    expect(Artisan::call('monitor:check'))->toBe(1)
        ->and(ArrayDriver::$sent[0]['text'])->toContain('backup_stale')->toContain('27.5 hours');
});

it('alerts when background jobs keep failing', function (): void {
    backupMadeHoursAgo(1);
    $failure = fn (CarbonImmutable $at): array => ['uuid' => (string) Str::uuid(), 'connection' => 'database', 'queue' => 'default', 'payload' => '{}', 'exception' => 'boom', 'failed_at' => $at];
    DB::table('failed_jobs')->insert(array_map(fn (int $i): array => $failure(CarbonImmutable::now()->subMinutes($i)), range(1, 9)));
    DB::table('failed_jobs')->insert(array_map(fn (int $i): array => $failure(CarbonImmutable::now()->subHours(2)), range(1, 5)));

    // Nine in the last hour: below ten.
    expect(Artisan::call('monitor:check'))->toBe(0);

    DB::table('failed_jobs')->insert($failure(CarbonImmutable::now()));
    expect(Artisan::call('monitor:check'))->toBe(1)
        ->and(ArrayDriver::$sent[0]['text'])->toContain('jobs_failing')->toContain('10 background jobs');
});

it('is scheduled every fifteen minutes', function (): void {
    $checks = collect(app(Schedule::class)->events())->filter(fn (Event $event): bool => str_contains((string) $event->command, 'monitor:check'));

    expect($checks)->toHaveCount(1)
        ->and($checks->first()->expression)->toBe('*/15 * * * *');
});

it('answers /up only while the database and the cache answer', function (): void {
    $this->get('/up')->assertOk();

    // A cache that keeps nothing: down, and the page names only what failed.
    config(['cache.stores.forgetful' => ['driver' => 'null'], 'cache.default' => 'forgetful', 'app.debug' => false]);
    $down = $this->getJson('/up');
    $down->assertStatus(500)->assertExactJson(['status' => 'down']);
});
