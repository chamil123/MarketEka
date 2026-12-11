<?php

declare(strict_types=1);

use App\Modules\Identity\Contracts\StaffRole;
use App\Shared\Audit\Actor;
use App\Shared\Audit\AuditEntry;
use App\Shared\Audit\AuditLog;
use App\Shared\Audit\AuditPartitions;
use Carbon\CarbonImmutable;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Page;

/**
 * The audit log (ADM-04, 11 §13, 12): every staff action and security event, append-only,
 * readable by super administrators.
 */
it('records who did what, on what, before and after, when and from where', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-27 08:30:00', 'UTC'));
    $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.7', 'HTTP_USER_AGENT' => 'Test browser']);
    $this->get('/up'); // gives the container a request, as a web request would

    $entry = app(AuditLog::class)->record(
        'catalogue.category.updated', 'category', 42,
        before: ['name_en' => 'Cars'], after: ['name_en' => 'Cars and vans'],
        reason: 'Merged two categories', actor: Actor::staff(7),
    );

    $stored = AuditEntry::query()->findOrFail($entry->id);
    expect($stored->actor_type->value)->toBe('staff')
        ->and($stored->actor_id)->toBe(7)
        ->and($stored->subject_type)->toBe('category')
        ->and($stored->subject_id)->toBe('42')
        ->and($stored->before)->toEqual(['name_en' => 'Cars'])
        ->and($stored->after)->toEqual(['name_en' => 'Cars and vans'])
        ->and($stored->reason)->toBe('Merged two categories')
        ->and($stored->created_at->toIso8601ZuluString())->toBe('2026-11-27T08:30:00Z');
});

it('never writes secrets, wherever they appear', function (): void {
    $entry = app(AuditLog::class)->record('staff.account.created', after: [
        'email' => 'a@marketeka.com', 'password' => 'hunter2hunter2', 'nested' => ['totp_secret' => 'JBSW', 'code' => '123456'],
    ], actor: Actor::system());

    expect($entry->fresh()?->after)->toEqual([
        'email' => 'a@marketeka.com', 'password' => '[hidden]', 'nested' => ['totp_secret' => '[hidden]', 'code' => '[hidden]'],
    ]);
});

it('accepts only actions named module.subject.verb', function (string $action): void {
    expect(fn () => app(AuditLog::class)->record($action, actor: Actor::system()))->toThrow(InvalidArgumentException::class);
})->with(['signed in', 'Staff.SignedIn', 'staff', 'staff.', '.signed_in']);

it('cannot be changed or deleted through the application', function (): void {
    $entry = app(AuditLog::class)->record('staff.signed_in', 'staff_user', 1, actor: Actor::staff(1));

    expect(fn () => $entry->update(['action' => 'staff.signed_out']))->toThrow(LogicException::class)
        ->and(fn () => $entry->delete())->toThrow(LogicException::class)
        ->and(fn () => AuditEntry::query()->where('id', $entry->id)->update(['action' => 'x.y']))->toThrow(LogicException::class)
        ->and(fn () => AuditEntry::query()->where('id', $entry->id)->delete())->toThrow(LogicException::class)
        ->and(AuditEntry::query()->findOrFail($entry->id)->action)->toBe('staff.signed_in');
});

it('labels every action the code records, in English, Sinhala and Tamil', function (): void {
    $actions = [];
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(app_path(), FilesystemIterator::SKIP_DOTS));
    foreach ($files as $file) {
        if ($file instanceof SplFileInfo && $file->getExtension() === 'php') {
            // Code only: examples in comments do not count.
            $code = implode('', array_map(
                static fn ($token) => is_array($token) ? (in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true) ? '' : $token[1]) : $token,
                token_get_all((string) file_get_contents($file->getPathname())),
            ));
            preg_match_all("/->record\(\s*'([a-z0-9_.]+)'/", $code, $found);
            $actions = [...$actions, ...$found[1]];
        }
    }
    $actions = array_values(array_unique($actions));
    expect($actions)->not->toBeEmpty();

    foreach (['en', 'si', 'ta'] as $locale) {
        $labels = Arr::dot((array) trans('backoffice::audit.actions', [], $locale));
        foreach ($actions as $action) {
            expect(isset($labels[$action]))->toBeTrue("{$action} has no label in {$locale} (BackOffice/lang/{$locale}/audit.php)");
        }
    }
});

it('shows the log to super administrators only', function (): void {
    signInAsStaff(staffMember(StaffRole::Administrator));
    $this->get('/staff/audit')->assertForbidden()->assertInertia(fn (Page $page) => $page->component('Error')->where('status', 403));

    signInAsStaff(staffMember(StaffRole::SuperAdministrator));
    $this->get('/staff/audit')->assertOk()->assertInertia(fn (Page $page) => $page->component('audit/Index'));
});

it('lists entries newest first, with names, and filters them', function (): void {
    $audit = app(AuditLog::class);
    $viewer = signInAsStaff(staffMember(StaffRole::SuperAdministrator));
    $viewer->update(['name' => 'Kamala Silva']);

    $this->travelTo(CarbonImmutable::parse('2026-11-20 10:00:00', 'UTC'));
    $audit->record('staff.sign_in_failed', after: ['email' => 'x@marketeka.com'], actor: Actor::guest());
    $this->travelTo(CarbonImmutable::parse('2026-11-26 10:00:00', 'UTC'));
    $audit->record('staff.signed_in', 'staff_user', $viewer->id, actor: Actor::staff($viewer->id));
    $audit->record('catalogue.category.updated', 'category', 3, actor: Actor::staff($viewer->id));

    $this->get('/staff/audit')->assertInertia(fn (Page $page) => $page
        ->where('entries.total', 3)
        ->where('entries.rows.0.action', 'catalogue.category.updated')
        ->where('entries.rows.0.actor.name', 'Kamala Silva')
        // shown in Sri Lanka's time, in the page's language
        ->where('entries.rows.1.at', fn (string $at) => str_contains($at, '15:30'))
        ->where('entries.rows.1.subject.name', 'Kamala Silva')
        ->where('entries.rows.2.actor.type', 'guest'));

    $this->get('/staff/audit?filter[action]=staff.')->assertInertia(fn (Page $page) => $page->where('entries.total', 2));
    $this->get('/staff/audit?filter[actor_type]=guest')->assertInertia(fn (Page $page) => $page->where('entries.total', 1));
    $this->get('/staff/audit?filter[from]=2026-11-21')->assertInertia(fn (Page $page) => $page->where('entries.total', 2));
    $this->get('/staff/audit?filter[to]=2026-11-20')->assertInertia(fn (Page $page) => $page->where('entries.total', 1));
    $this->get('/staff/audit?filter[subject_type]=category&filter[subject_id]=3')->assertInertia(fn (Page $page) => $page
        ->where('entries.total', 1)
        ->where('query.filters', ['subject_type' => 'category', 'subject_id' => '3']));
});

it('shows one entry in full', function (): void {
    $viewer = signInAsStaff(staffMember(StaffRole::SuperAdministrator));
    $entry = app(AuditLog::class)->record('staff.account.suspended', 'staff_user', 99, before: ['status' => 'active'], after: ['status' => 'suspended'], reason: 'Left the company', actor: Actor::staff($viewer->id));

    $this->get("/staff/audit/{$entry->id}")->assertOk()->assertInertia(fn (Page $page) => $page
        ->component('audit/Show')
        ->where('entry.reason', 'Left the company')
        ->where('entry.before', ['status' => 'active'])
        ->where('entry.after', ['status' => 'suspended'])
        ->where('back', '/staff/audit'));

    $this->get('/staff/audit/999999')->assertNotFound()->assertInertia(fn (Page $page) => $page->component('Error')->where('status', 404));
});

it('prepares monthly partitions on MySQL, and does nothing elsewhere', function (): void {
    expect(AuditPartitions::initialClause(CarbonImmutable::parse('2026-11-27', 'UTC')))->toBe(
        'PARTITION BY RANGE COLUMNS(created_at) ('
        ."PARTITION p202611 VALUES LESS THAN ('2026-12-01'), PARTITION p202612 VALUES LESS THAN ('2027-01-01'), "
        ."PARTITION p202701 VALUES LESS THAN ('2027-02-01'), PARTITION p202702 VALUES LESS THAN ('2027-03-01'), "
        .'PARTITION pmax VALUES LESS THAN (MAXVALUE))',
    );

    if (DB::getDriverName() !== 'mysql') {
        expect(AuditPartitions::ensure(DB::connection()))->toBe([]);
        $this->artisan('audit:partitions')->assertSuccessful();

        return;
    }

    // The migration made this month and the next three. Two months on, two more are needed.
    // (ALTER TABLE commits in MySQL, so these partitions outlive the test; the next run migrates afresh.)
    $now = CarbonImmutable::now('UTC')->startOfMonth();
    expect(AuditPartitions::ensure(DB::connection(), $now->addMonths(2)))->toBe([AuditPartitions::name($now->addMonths(4)), AuditPartitions::name($now->addMonths(5))])
        ->and(AuditPartitions::ensure(DB::connection(), $now->addMonths(2)))->toBe([]);

    // A date filter reads only the months it covers (partition pruning).
    $partitions = (string) DB::select('EXPLAIN SELECT * FROM audit_logs WHERE created_at >= ?', [$now->addMonths(3)->toDateTimeString()])[0]->partitions;
    expect(str_contains($partitions, AuditPartitions::name($now)))->toBeFalse()
        ->and(str_contains($partitions, AuditPartitions::name($now->addMonths(3))))->toBeTrue();

    // Rows land in the partition of their month.
    $this->travelTo($now->addMonths(4)->addDays(3));
    app(AuditLog::class)->record('staff.signed_in', actor: Actor::system());
    expect(DB::selectOne('SELECT COUNT(*) AS n FROM audit_logs PARTITION ('.AuditPartitions::name($now->addMonths(4)).')')->n)->toBe(1);

    // ALTER TABLE ended the test's transaction, so rows written since are committed: remove them.
    DB::statement('TRUNCATE TABLE audit_logs');
});
