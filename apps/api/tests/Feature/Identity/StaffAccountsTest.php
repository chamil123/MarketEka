<?php

declare(strict_types=1);

use App\Modules\Identity\Contracts\StaffAccounts;
use App\Modules\Identity\Contracts\StaffRole;
use App\Modules\Identity\Contracts\StaffStatus;
use App\Modules\Identity\Contracts\SuspendOutcome;
use App\Modules\Identity\Models\StaffUser;
use App\Shared\Audit\AuditEntry;
use App\Shared\I18n\Locale;
use Illuminate\Support\Facades\Hash;

it('creates the first super administrator from the command line, asking for the password', function (): void {
    $this->artisan('staff:create', ['email' => ' Nimali@marketeka.com ', '--name' => 'Nimali Perera', '--role' => ['super_administrator'], '--locale' => 'si'])
        ->expectsQuestion('Password (at least 12 characters)', 'a long enough secret')
        ->expectsQuestion('Password again', 'a long enough secret')
        ->assertSuccessful();

    $staff = StaffUser::query()->where('email', 'nimali@marketeka.com')->firstOrFail();
    $member = $staff->toMember();

    expect($member->roles)->toBe([StaffRole::SuperAdministrator])
        ->and($member->locale)->toBe(Locale::Sinhala)
        ->and($member->totpEnrolled)->toBeFalse()
        ->and(str_starts_with($staff->password, '$argon2id$'))->toBeTrue('passwords are hashed with Argon2id (12)')
        ->and(Hash::check('a long enough secret', $staff->password))->toBeTrue();

    $entry = AuditEntry::query()->where('action', 'staff.account.created')->sole();
    expect($entry->actor_type->value)->toBe('system')
        ->and($entry->after)->toEqual(['name' => 'Nimali Perera', 'email' => 'nimali@marketeka.com', 'roles' => ['super_administrator']]);
});

it('refuses a short password, an unknown role and a taken email', function (): void {
    $this->artisan('staff:create', ['email' => 'a@marketeka.com', '--name' => 'A', '--role' => ['support']])
        ->expectsQuestion('Password (at least 12 characters)', 'short')
        ->expectsQuestion('Password again', 'short')
        ->assertFailed();

    $this->artisan('staff:create', ['email' => 'a@marketeka.com', '--name' => 'A', '--role' => ['owner']])->assertFailed();

    StaffUser::factory()->create(['email' => 'taken@marketeka.com']);
    $this->artisan('staff:create', ['email' => 'taken@marketeka.com', '--name' => 'B', '--role' => ['support']])
        ->expectsQuestion('Password (at least 12 characters)', 'a long enough secret')
        ->expectsQuestion('Password again', 'a long enough secret')
        ->assertFailed();

    expect(StaffUser::query()->count())->toBe(1);
});

it('allows at most two super administrators (08 §10)', function (): void {
    $accounts = app(StaffAccounts::class);
    $accounts->create('First', 'first@marketeka.com', 'a long enough secret', [StaffRole::SuperAdministrator]);
    $accounts->create('Second', 'second@marketeka.com', 'a long enough secret', [StaffRole::SuperAdministrator]);

    expect(fn () => $accounts->create('Third', 'third@marketeka.com', 'a long enough secret', [StaffRole::SuperAdministrator]))
        ->toThrow(DomainException::class, 'limited to 2');
});

it('suspends an account with a reason, but never one\'s own or a higher one', function (): void {
    $accounts = app(StaffAccounts::class);
    $administrator = staffMember(StaffRole::Administrator);
    $moderator = staffMember(StaffRole::Moderator);
    $superAdministrator = staffMember(StaffRole::SuperAdministrator);

    expect($accounts->suspend($administrator->id, $administrator->id, 'testing myself'))->toBe(SuspendOutcome::Self)
        ->and($accounts->suspend($superAdministrator->id, $administrator->id, 'trying to go above'))->toBe(SuspendOutcome::Outranks)
        ->and($accounts->suspend(999_999, $administrator->id, 'nobody'))->toBe(SuspendOutcome::NotFound)
        ->and($accounts->suspend($moderator->id, $administrator->id, 'Left the company on Friday'))->toBe(SuspendOutcome::Suspended)
        ->and($accounts->suspend($moderator->id, $administrator->id, 'Left the company on Friday'))->toBe(SuspendOutcome::AlreadySuspended)
        ->and($moderator->fresh()?->status)->toBe(StaffStatus::Suspended);

    $entry = AuditEntry::query()->where('action', 'staff.account.suspended')->sole();
    expect($entry->actor_id)->toBe($administrator->id)
        ->and($entry->subject_id)->toBe((string) $moderator->id)
        ->and($entry->reason)->toBe('Left the company on Friday')
        ->and($entry->before)->toEqual(['status' => 'active'])
        ->and($entry->after)->toEqual(['status' => 'suspended']);
});

it('never puts the password or TOTP secret into what other modules see', function (): void {
    $staff = staffMember(StaffRole::Support);

    $json = (string) json_encode($staff);
    $fields = array_keys(get_object_vars($staff->toMember()));

    expect(str_contains($json, 'totp_secret'))->toBeFalse()
        ->and(str_contains($json, '"password"'))->toBeFalse()
        ->and($fields)->toBe(['id', 'name', 'email', 'status', 'locale', 'roles', 'permissions', 'totpEnrolled', 'lastSignInAt']);
});
