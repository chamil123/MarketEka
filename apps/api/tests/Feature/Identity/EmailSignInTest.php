<?php

declare(strict_types=1);

use App\Modules\Identity\Contracts\EmailAddress;
use App\Modules\Identity\Models\BlockedNumber;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Models\UserIdentity;
use App\Modules\Notifications\Channels\ArrayDriver;
use App\Shared\Audit\AuditEntry;
use App\Shared\Features\Features;
use Illuminate\Testing\TestResponse;

/**
 * Email sign-in (K-1-12, ACC-03): a code to an email address, for people without a Sri Lankan
 * number, with the rules of phone codes; adding or replacing a member's address; re-verification
 * by email for members without a phone.
 */
function askForEmailCode(string $email = 'dilani@example.com', array $extra = []): TestResponse
{
    return test()->withHeaders(fromWebsite())->postJson('/api/v1/auth/email', ['email' => $email, ...$extra]);
}

function enterEmailCode(?string $code, string $email = 'dilani@example.com'): TestResponse
{
    return test()->withHeaders(fromWebsite())->postJson('/api/v1/auth/email/verify', ['email' => $email, 'code' => $code]);
}

function signInByEmail(string $email = 'dilani@example.com'): TestResponse
{
    askForEmailCode($email)->assertOk();

    // Codes go to the address as it is kept: lower-cased.
    return enterEmailCode(lastCodeSentTo(mb_strtolower($email)), $email);
}

it('reads email addresses, lower-cased, and refuses what is not one', function (string $typed, ?string $kept): void {
    expect(EmailAddress::parse($typed)?->address)->toBe($kept);
})->with([
    [' Dilani.Perera@Example.COM ', 'dilani.perera@example.com'],
    ['owner+marketeka@mail.lk', 'owner+marketeka@mail.lk'],
    ['name@localhost', null],         // no dot in the domain
    ['name@[127.0.0.1]', null],       // an IP address
    ['077 123 4567', null],
    ['two@@example.com', null],
    ['', null],
]);

it('signs a person in by a code to their email, without a link, and makes an account with no phone', function (): void {
    askForEmailCode('Dilani@Example.com')->assertOk()->assertJsonPath('data', [
        'email' => 'dilani@example.com', 'code_length' => 6, 'expires_in' => 300, 'resend_in' => 30,
    ]);

    expect(ArrayDriver::$sent)->toHaveCount(1)
        ->and(ArrayDriver::$sent[0]['channel'])->toBe('email')
        ->and(ArrayDriver::$sent[0]['text'])->not->toContain('http')
        ->and(ArrayDriver::$sent[0]['text'])->toContain('Marketeka never asks for it');

    $response = enterEmailCode(lastCodeSentTo('dilani@example.com'), 'DILANI@example.com')->assertOk();
    expect($response->json('data.new'))->toBeTrue()
        ->and($response->json('data.user.email'))->toBe('dilani@example.com')
        ->and($response->json('data.user.phone'))->toBeNull()
        ->and($response->json('data.token'))->toBeNull();

    $this->withHeaders(fromWebsite())->getJson('/api/v1/me')->assertOk()->assertJsonPath('data.email', 'dilani@example.com');
    $user = User::query()->sole();
    expect($user->email_verified_at)->not->toBeNull()
        ->and(UserIdentity::query()->where('user_id', $user->id)->pluck('provider')->all())->toBe(['email'])
        ->and(AuditEntry::query()->where('action', 'identity.member.created')->sole()->after)->toBe(['verified_via' => 'email'])
        ->and(AuditEntry::query()->where('action', 'identity.member.signed_in')->sole()->after)->toBe(['by' => 'email']);
});

it('signs the same address into the same account, and keeps the rules of codes', function (): void {
    signInByEmail()->assertOk()->assertJsonPath('data.new', true);
    $this->travel(31)->seconds();
    signInByEmail('DILANI@EXAMPLE.COM')->assertOk()->assertJsonPath('data.new', false);
    expect(User::query()->count())->toBe(1);

    // A wrong code counts against the address; the next code waits its turn.
    $this->travel(61)->seconds();
    askForEmailCode()->assertOk();
    $code = lastCodeSentTo('dilani@example.com');
    enterEmailCode($code === '000000' ? '111111' : '000000')->assertUnprocessable()->assertJsonPath('error.code', 'otp_wrong');
    askForEmailCode()->assertStatus(429);
});

it('refuses an address that is not one, a failed bot check, and email codes while they are switched off', function (): void {
    askForEmailCode('not an address')->assertUnprocessable()
        ->assertJsonPath('error.code', 'invalid_email')
        ->assertJsonPath('error.fields.email.0', 'Enter an email address, such as name@example.com.');

    app(Features::class)->set('otp_email', false, 1, 'Email provider outage tonight');
    askForEmailCode()->assertStatus(503)->assertJsonPath('error.code', 'feature_off');
    expect(ArrayDriver::$sent)->toBe([]);
});

it('opens no account for the address of a banned account whose data was erased', function (): void {
    BlockedNumber::query()->create(['hash' => BlockedNumber::hashOf('banned@example.com'), 'until' => now()->addYear(), 'created_at' => now()]);

    signInByEmail('banned@example.com')->assertForbidden()->assertJsonPath('error.code', 'account_closed');
    expect(User::query()->count())->toBe(0);
});

it('lets a member add an email by a code to it, and then sign in with it', function (): void {
    signInMemberByCode()->assertOk();
    // An address can sign in, so even the first one needs a fresh code (security review, 9 Dec 2026).
    $this->withHeaders(fromWebsite())->postJson('/api/v1/me/email', ['email' => 'nimal@example.com'])->assertForbidden()
        ->assertJsonPath('error.code', 'reverification_required');
    confirmItIsMe();
    $this->withHeaders(fromWebsite())->postJson('/api/v1/me/email', ['email' => 'Nimal@Example.com'])->assertOk()
        ->assertJsonPath('data.email', 'nimal@example.com');
    $this->withHeaders(fromWebsite())->postJson('/api/v1/me/email/verify', ['email' => 'nimal@example.com', 'code' => lastCodeSentTo('nimal@example.com')])->assertOk()
        ->assertJsonPath('data.email', 'nimal@example.com')
        ->assertJsonPath('data.phone', '077 123 4567');

    expect(AuditEntry::query()->where('action', 'identity.email.added')->sole()->after)->toBe(['email' => 'n•••@example.com']);
    // The member's phone hears of it, without the address (no addresses by SMS or WhatsApp).
    $told = collect(ArrayDriver::$sent)->last(fn (array $sent): bool => $sent['destination'] === '+94771234567');
    expect($told['text'])->toContain('email address of your Marketeka account was changed')->not->toContain('@');

    // The same account, by email now.
    $this->travel(61)->seconds();
    signInByEmail('nimal@example.com')->assertOk()->assertJsonPath('data.new', false)->assertJsonPath('data.user.phone', '077 123 4567');
    expect(User::query()->count())->toBe(1);
});

it('asks for a fresh code before replacing an address, and tells the old address', function (): void {
    User::factory()->withPhone()->create(['email' => 'old@example.com', 'email_verified_at' => now()]);
    signInMemberByCode()->assertOk();

    $this->withHeaders(fromWebsite())->postJson('/api/v1/me/email', ['email' => 'old@example.com'])->assertUnprocessable()->assertJsonPath('error.code', 'email_already_yours');
    $this->withHeaders(fromWebsite())->postJson('/api/v1/me/email', ['email' => 'new@example.com'])->assertForbidden()->assertJsonPath('error.code', 'reverification_required');

    $this->travel(31)->seconds();
    $this->withHeaders(fromWebsite())->postJson('/api/v1/me/verify-again')->assertOk();
    $this->withHeaders(fromWebsite())->postJson('/api/v1/me/verify-again/confirm', ['code' => lastCodeSentTo('+94771234567')])->assertOk();
    $this->withHeaders(fromWebsite())->postJson('/api/v1/me/email', ['email' => 'new@example.com'])->assertOk();
    $this->withHeaders(fromWebsite())->postJson('/api/v1/me/email/verify', ['email' => 'new@example.com', 'code' => lastCodeSentTo('new@example.com')])->assertOk()
        ->assertJsonPath('data.email', 'new@example.com');

    $told = collect(ArrayDriver::$sent)->firstWhere('destination', 'old@example.com');
    expect($told['text'] ?? '')->toContain('n•••@example.com')
        ->and(AuditEntry::query()->where('action', 'identity.email.changed')->sole()->before)->toBe(['email' => 'o•••@example.com'])
        ->and(UserIdentity::query()->where('provider', 'email')->pluck('provider_uid')->all())->toBe(['new@example.com']);
});

it('says an address is on another account only after the code proves it is theirs', function (): void {
    User::factory()->create(['email' => 'taken@example.com', 'email_verified_at' => now()]);
    signInMemberByCode()->assertOk();
    confirmItIsMe();

    $this->withHeaders(fromWebsite())->postJson('/api/v1/me/email', ['email' => 'taken@example.com'])->assertOk();
    $this->withHeaders(fromWebsite())->postJson('/api/v1/me/email/verify', ['email' => 'taken@example.com', 'code' => '12'])->assertUnprocessable()->assertJsonPath('error.code', 'otp_wrong');
    $this->withHeaders(fromWebsite())->postJson('/api/v1/me/email/verify', ['email' => 'taken@example.com', 'code' => lastCodeSentTo('taken@example.com')])
        ->assertStatus(409)->assertJsonPath('error.code', 'email_taken');
});

it('confirms a member without a phone by a code to their email, and makes their first number the main one', function (): void {
    signInByEmail()->assertOk();

    $this->travel(31)->seconds();
    $this->withHeaders(fromWebsite())->postJson('/api/v1/me/verify-again')->assertOk()
        ->assertJsonPath('data.channel', 'email')
        ->assertJsonPath('data.phone', null)
        ->assertJsonPath('data.email', 'dilani@example.com');
    $this->withHeaders(fromWebsite())->postJson('/api/v1/me/verify-again/confirm', ['code' => lastCodeSentTo('dilani@example.com')])->assertOk();

    // Her brother's number, verified by him, for her ads (FR-A3).
    $this->withHeaders(fromWebsite())->postJson('/api/v1/me/phones', ['phone' => '077 765 4321'])->assertOk();
    $this->withHeaders(fromWebsite())->postJson('/api/v1/me/phones/verify', ['phone' => '077 765 4321', 'code' => lastCodeSentTo('+94777654321')])->assertOk()
        ->assertJsonPath('data.0.primary', true);
    $this->withHeaders(fromWebsite())->getJson('/api/v1/me')->assertJsonPath('data.phone', '077 765 4321');
});

it('tells a member without a phone of a sign-in from a new device by email', function (): void {
    signInByEmail()->assertOk();
    $this->travel(61)->seconds();

    $this->withHeaders(['Origin' => '', 'Referer' => ''])->postJson('/api/v1/auth/email', ['email' => 'dilani@example.com'])->assertOk();
    $this->withHeaders(['Origin' => '', 'Referer' => ''])->postJson('/api/v1/auth/email/verify', [
        'email' => 'dilani@example.com', 'code' => lastCodeSentTo('dilani@example.com'), 'device_name' => 'Pixel 9', 'device_id' => 'app-1',
    ])->assertOk()->assertJsonPath('data.new', false);

    $alert = collect(ArrayDriver::$sent)->last();
    expect($alert['channel'])->toBe('email')
        ->and($alert['destination'])->toBe('dilani@example.com')
        ->and($alert['text'])->toContain('New sign-in to your Marketeka account');
});
