<?php

declare(strict_types=1);

use App\Modules\Identity\Contracts\StaffRole;
use App\Modules\Identity\Database\Factories\StaffUserFactory;
use App\Modules\Identity\Models\StaffUser;
use App\Modules\Identity\Models\User;
use App\Shared\Audit\AuditEntry;
use Illuminate\Support\Facades\Auth;
use Inertia\Testing\AssertableInertia as Page;

/**
 * Staff sign-in (12): password plus TOTP, both mandatory; a separate sign-in path and session;
 * 30 minutes idle; every success and failure in the audit log.
 */
function actions(): array
{
    return AuditEntry::query()->orderBy('id')->pluck('action')->all();
}

it('shows the sign-in page to someone signed out, and sends them there from any staff page', function (): void {
    $this->get('/staff')->assertRedirect('/staff/sign-in');

    $this->get('/staff/sign-in')
        ->assertOk()
        ->assertInertia(fn (Page $page) => $page->component('auth/SignIn')->where('submit', '/staff/sign-in')->where('signedOut', null)->where('staff', null));
});

it('signs in with password and code, in a staff session of its own', function (): void {
    $staff = staffMember(StaffRole::Moderator);

    $this->post('/staff/sign-in', ['email' => strtoupper($staff->email), 'password' => StaffUserFactory::PASSWORD])
        ->assertRedirect('/staff/sign-in/code')
        ->assertCookie('marketeka_staff')
        ->assertCookieMissing('marketeka_session');

    $this->get('/staff')->assertRedirect('/staff/sign-in'); // the password alone is not enough

    $this->get('/staff/sign-in/code')->assertOk()->assertInertia(fn (Page $page) => $page->component('auth/Code'));
    $this->post('/staff/sign-in/code', ['code' => totpNow()])->assertRedirect('/staff');

    $this->get('/staff')->assertOk()->assertInertia(fn (Page $page) => $page
        ->component('Home')
        ->where('staff.id', $staff->id)
        ->where('staff.roles', ['moderator']));

    expect(actions())->toBe(['staff.signed_in'])
        ->and($staff->fresh()?->last_login_at)->not->toBeNull();

    // The member side knows nothing of it: separate guard, session and cookie.
    $this->getJson('/api/v1/me')->assertUnauthorized();
});

it('sets up TOTP at the first sign-in, then signs in', function (): void {
    $staff = StaffUser::factory()->role(StaffRole::Support)->create();

    $this->post('/staff/sign-in', ['email' => $staff->email, 'password' => StaffUserFactory::PASSWORD])->assertRedirect('/staff/sign-in/set-up');
    $this->get('/staff/sign-in/code')->assertRedirect('/staff/sign-in/set-up');

    $first = $this->get('/staff/sign-in/set-up')->assertOk();
    $first->assertInertia(fn (Page $page) => $page->component('auth/SetUp')->has('qr')->has('secret'));
    $secret = str_replace(' ', '', (string) $first->viewData('page')['props']['secret']);

    // A reload shows the same secret, so a code already scanned keeps working.
    $this->get('/staff/sign-in/set-up')->assertInertia(fn (Page $page) => $page->where('secret', trim(chunk_split($secret, 4, ' '))));
    expect(str_starts_with((string) $first->viewData('page')['props']['qr'], 'data:image/svg+xml;base64,'))->toBeTrue()
        ->and($staff->fresh()?->getRawOriginal('totp_secret'))->not->toBe($secret); // encrypted at rest (12)

    $this->post('/staff/sign-in/set-up', ['code' => totpNow($secret)])->assertRedirect('/staff');

    expect(actions())->toBe(['staff.totp_enrolled', 'staff.signed_in'])
        ->and($staff->fresh()?->totp_confirmed_at)->not->toBeNull();
});

it('refuses a wrong password without saying which part was wrong, and records it', function (): void {
    $staff = staffMember(StaffRole::Moderator);

    $this->from('/staff/sign-in')->post('/staff/sign-in', ['email' => $staff->email, 'password' => 'not the password'])
        ->assertRedirect('/staff/sign-in');
    $this->from('/staff/sign-in')->post('/staff/sign-in', ['email' => 'nobody@marketeka.com', 'password' => 'whatever'])
        ->assertRedirect('/staff/sign-in');

    $this->get('/staff/sign-in')->assertInertia(fn (Page $page) => $page
        ->where('errors.email', 'That email and password do not match an active staff account.'));

    $failures = AuditEntry::query()->where('action', 'staff.sign_in_failed')->orderBy('id')->get();
    expect($failures)->toHaveCount(2)
        ->and($failures[0]->subject_id)->toBe((string) $staff->id)
        ->and($failures[1]->subject_id)->toBeNull()
        ->and($failures[1]->after)->toEqual(['email' => 'nobody@marketeka.com'])
        ->and($failures[0]->actor_type->value)->toBe('guest');
});

it('says so in the staff member\'s language', function (): void {
    $this->withHeader('Accept-Language', 'ta')->from('/staff/sign-in')
        ->post('/staff/sign-in', ['email' => 'nobody@marketeka.com', 'password' => 'whatever']);

    $this->get('/staff/sign-in')->assertInertia(fn (Page $page) => $page
        ->where('errors.email', 'அந்த மின்னஞ்சலும் கடவுச்சொல்லும் செயலில் உள்ள எந்தப் பணியாளர் கணக்குடனும் பொருந்தவில்லை.'));

    $this->withHeader('Accept-Language', 'si')->from('/staff/sign-in')->post('/staff/sign-in', ['email' => '', 'password' => '']);
    $this->get('/staff/sign-in')->assertInertia(fn (Page $page) => $page
        ->where('errors.email', 'ඊමේල් අවශ්‍යයි.')
        ->where('app.locale', 'si'));
});

it('refuses a wrong or reused code', function (): void {
    $staff = staffMember(StaffRole::Moderator);

    $this->post('/staff/sign-in', ['email' => $staff->email, 'password' => StaffUserFactory::PASSWORD]);
    $this->from('/staff/sign-in/code')->post('/staff/sign-in/code', ['code' => '000000'])->assertRedirect('/staff/sign-in/code');
    expect(Auth::guard('staff')->check())->toBeFalse();

    $code = totpNow();
    $this->post('/staff/sign-in/code', ['code' => $code])->assertRedirect('/staff');
    $this->post('/staff/sign-out')->assertRedirect('/staff/sign-in');

    // The same code again, within its 30 seconds: refused, it has been used.
    $this->post('/staff/sign-in', ['email' => $staff->email, 'password' => StaffUserFactory::PASSWORD]);
    $this->from('/staff/sign-in/code')->post('/staff/sign-in/code', ['code' => $code])->assertRedirect('/staff/sign-in/code');

    expect(actions())->toBe(['staff.totp_failed', 'staff.signed_in', 'staff.signed_out', 'staff.totp_failed']);
});

it('stops guessing after five failures a minute', function (): void {
    $this->freezeTime(); // so the wait in the message is exactly a minute however long the attempts take
    $staff = staffMember(StaffRole::Moderator);

    foreach (range(1, 5) as $_) {
        $this->from('/staff/sign-in')->post('/staff/sign-in', ['email' => $staff->email, 'password' => 'wrong guess']);
    }
    $this->from('/staff/sign-in')->post('/staff/sign-in', ['email' => $staff->email, 'password' => StaffUserFactory::PASSWORD])
        ->assertRedirect('/staff/sign-in');

    $this->get('/staff/sign-in')->assertInertia(fn (Page $page) => $page
        ->where('errors.email', fn (string $message) => $message === 'Too many sign-in attempts. Try again in one minute.'));
    expect(AuditEntry::query()->where('action', 'staff.sign_in_failed')->count())->toBe(5);

    $this->travel(61)->seconds();
    $this->post('/staff/sign-in', ['email' => $staff->email, 'password' => StaffUserFactory::PASSWORD])->assertRedirect('/staff/sign-in/code');
});

it('refuses a suspended account, even with the right password', function (): void {
    $staff = StaffUser::factory()->withTotp()->suspended()->role(StaffRole::Moderator)->create();

    $this->from('/staff/sign-in')->post('/staff/sign-in', ['email' => $staff->email, 'password' => StaffUserFactory::PASSWORD])
        ->assertRedirect('/staff/sign-in');

    expect(actions())->toBe(['staff.sign_in_refused']);
});

it('forgets a password check that is not followed by a code within five minutes', function (): void {
    $staff = staffMember(StaffRole::Moderator);

    $this->post('/staff/sign-in', ['email' => $staff->email, 'password' => StaffUserFactory::PASSWORD]);
    $this->travel(6)->minutes();

    $this->post('/staff/sign-in/code', ['code' => totpNow()])->assertRedirect('/staff/sign-in');
    expect(Auth::guard('staff')->check())->toBeFalse();
});

it('signs out after 30 minutes without a request, and says why', function (): void {
    $staff = signInAsStaff(staffMember(StaffRole::Moderator));

    $this->get('/staff')->assertOk();
    $this->travel(29)->minutes();
    $this->get('/staff')->assertOk();
    $this->travel(31)->minutes();

    $this->get('/staff')->assertRedirect('/staff/sign-in');
    $this->get('/staff/sign-in')->assertInertia(fn (Page $page) => $page->where('signedOut', 'idle'));

    $ended = AuditEntry::query()->where('action', 'staff.session_ended')->sole();
    expect($ended->after)->toEqual(['reason' => 'idle'])->and($ended->actor_id)->toBe($staff->id);
});

it('ends the session of an account suspended while signed in', function (): void {
    $staff = signInAsStaff(staffMember(StaffRole::Moderator));
    $this->get('/staff')->assertOk();

    $staff->update(['status' => 'suspended']);

    $this->get('/staff')->assertRedirect('/staff/sign-in');
    $this->get('/staff/sign-in')->assertInertia(fn (Page $page) => $page->where('signedOut', 'suspended'));
});

it('signs out on request, and records it', function (): void {
    $staff = signInAsStaff(staffMember(StaffRole::Support));

    $this->post('/staff/sign-out')->assertRedirect('/staff/sign-in');
    $this->get('/staff')->assertRedirect('/staff/sign-in');

    expect(AuditEntry::query()->where('action', 'staff.signed_out')->sole()->actor_id)->toBe($staff->id);
});

it('keeps a member\'s session out of the back office', function (): void {
    $member = User::factory()->create();

    $this->actingAs($member)->get('/staff')->assertRedirect('/staff/sign-in');
});

it('turns away addresses outside the allow-list when one is set', function (): void {
    config(['staff.allowed_ips' => ['10.0.0.0/8']]);

    $this->get('/staff/sign-in', ['REMOTE_ADDR' => '203.0.113.5'])->assertForbidden();
    $this->withServerVariables(['REMOTE_ADDR' => '10.1.2.3'])->get('/staff/sign-in')->assertOk();
});
