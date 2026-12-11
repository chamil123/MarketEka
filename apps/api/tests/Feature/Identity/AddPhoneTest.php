<?php

declare(strict_types=1);

use App\Modules\Identity\Models\User;
use App\Modules\Identity\Models\UserPhone;
use App\Modules\Notifications\Channels\ArrayDriver;
use App\Shared\Audit\AuditEntry;
use Illuminate\Testing\TestResponse;

/**
 * Adding a number (K-2-07, BR1, BR5): a code to that number proves the member holds it; then it is
 * theirs, for their ads and to sign in with. A number belongs to one account at a time.
 */
function addNumber(string $phone): TestResponse
{
    return test()->withHeaders(fromWebsite())->postJson('/api/v1/me/phones', ['phone' => $phone]);
}

function confirmNumber(string $phone, ?string $code = null): TestResponse
{
    $e164 = '+94'.substr((string) preg_replace('/\D/', '', $phone), 1);

    return test()->withHeaders(fromWebsite())->postJson('/api/v1/me/phones/verify', ['phone' => $phone, 'code' => $code ?? lastCodeSentTo($e164)]);
}

beforeEach(function (): void {
    signInMemberByCode()->assertOk();
    confirmItIsMe();
});

it('asks for a fresh code first: a number can sign in, so a stolen session must not add one', function (): void {
    $this->travel(11)->minutes();

    addNumber('071 555 1234')->assertForbidden()->assertJsonPath('error.code', 'reverification_required');
    confirmNumber('071 555 1234', '123456')->assertForbidden()->assertJsonPath('error.code', 'reverification_required');
    expect(lastCodeSentTo('+94715551234'))->toBeNull();
});

it('tells the member on the number and the address they had, never only on the new number', function (): void {
    User::query()->sole()->forceFill(['email' => 'nimal@example.com', 'email_verified_at' => now()])->save();
    $this->app['auth']->forgetGuards(); // the next request reads the member afresh
    ArrayDriver::$sent = [];

    addNumber('071 555 1234')->assertOk();
    confirmNumber('071 555 1234')->assertOk();

    $told = collect(ArrayDriver::$sent)->filter(fn (array $sent): bool => str_contains($sent['text'], 'was added'));
    expect($told->pluck('destination')->all())->toBe(['+94771234567', 'nimal@example.com'])
        ->and($told->first()['channel'])->toBe('whatsapp')
        ->and($told->first()['text'])->toContain('071 *** 1234')->not->toContain('555');

    // The same number again changes nothing and tells no one again.
    ArrayDriver::$sent = [];
    $this->travel(31)->seconds();
    addNumber('071 555 1234')->assertUnprocessable()->assertJsonPath('error.code', 'phone_already_yours');
    expect(ArrayDriver::$sent)->toBe([]);
});

it('adds a number once its code comes back, and lists it after the sign-in number', function (): void {
    $this->withHeaders(fromWebsite())->getJson('/api/v1/me/phones')->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.number', '077 123 4567')
        ->assertJsonPath('data.0.primary', true);

    addNumber('071 555 1234')->assertOk()->assertJsonPath('data.phone', '071 555 1234')->assertJsonPath('data.channel', 'whatsapp');
    confirmNumber('071 555 1234')->assertOk()
        ->assertJsonPath('data.0.number', '077 123 4567')
        ->assertJsonPath('data.1', fn (array $phone) => $phone['number'] === '071 555 1234' && $phone['primary'] === false);

    $audit = AuditEntry::query()->where('action', 'identity.phone.added')->sole();
    expect($audit->after)->toEqual(['phone' => '071 *** 1234', 'verified_via' => 'whatsapp']);
});

it('lets the member sign in with the number they added', function (): void {
    addNumber('071 555 1234')->assertOk();
    confirmNumber('071 555 1234')->assertOk();
    $member = User::query()->sole();

    auth()->guard('web')->logout();
    $this->app['auth']->forgetGuards();
    $this->travel(31)->seconds();
    signInMemberByCode('+94715551234')->assertOk()->assertJsonPath('data.user.id', $member->public_id)->assertJsonPath('data.new', false);
});

it('refuses a number already on the account, and more numbers than allowed', function (): void {
    addNumber('077 123 4567')->assertUnprocessable()->assertJsonPath('error.code', 'phone_already_yours');

    foreach (['071 555 0001', '071 555 0002'] as $phone) {
        addNumber($phone)->assertOk();
        confirmNumber($phone)->assertOk();
        $this->travel(301)->seconds();
    }
    confirmItIsMe(); // ten minutes have passed
    addNumber('071 555 0003')->assertStatus(409)->assertJsonPath('error.code', 'phone_limit')
        ->assertJsonPath('error.message', 'You can have up to 3 numbers on your account.');
});

it('refuses a number on another account, but only once the code proves the person holds it', function (): void {
    User::factory()->withPhone('+94715551234')->create();

    addNumber('071 555 1234')->assertOk(); // no hint yet that the number has an account
    confirmNumber('071 555 1234', '000000')->assertUnprocessable()->assertJsonPath('error.code', 'otp_wrong');
    confirmNumber('071 555 1234')->assertStatus(409)->assertJsonPath('error.code', 'phone_taken');

    expect(UserPhone::query()->where('e164', '+94715551234')->count())->toBe(1);
});

it('never lets a sign-in code add a number', function (): void {
    // A sign-in code to the new number, sent but not used.
    $this->withHeaders(fromWebsite())->postJson('/api/v1/auth/otp', ['phone' => '071 555 1234'])->assertOk();

    confirmNumber('071 555 1234')->assertStatus(410)->assertJsonPath('error.code', 'otp_expired');
});
