<?php

declare(strict_types=1);

use App\Modules\Identity\Contracts\PhoneNumber;
use App\Modules\Identity\Models\OtpChallenge;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Models\UserPhone;
use App\Modules\Notifications\Channels\ArrayDriver;
use App\Modules\Notifications\Models\OutboundMessageLog;
use App\Shared\Audit\AuditEntry;
use App\Shared\Features\Features;
use App\Shared\Security\BotCheck;
use Illuminate\Database\QueryException;
use Illuminate\Testing\TestResponse;

/**
 * Phone sign-in (K-1-11, ACC-01; 10 §11, 12 §1.3): a code by WhatsApp, SMS as the fallback,
 * limits and waits, three tries, single use, and a session for the website or a token for apps.
 */
const WEBSITE = ['Origin' => 'http://localhost:3000', 'Referer' => 'http://localhost:3000/'];

function askForCode(string $phone = '077 123 4567', array $extra = [], array $headers = WEBSITE): TestResponse
{
    return test()->withHeaders($headers)->postJson('/api/v1/auth/otp', ['phone' => $phone, ...$extra]);
}

function enterCode(?string $code, string $phone = '0771234567', array $extra = [], array $headers = WEBSITE): TestResponse
{
    return test()->withHeaders($headers)->postJson('/api/v1/auth/otp/verify', ['phone' => $phone, 'code' => $code, ...$extra]);
}

it('reads Sri Lankan mobile numbers as people type them, and nothing else', function (string $typed, ?string $e164): void {
    expect(PhoneNumber::parse($typed)?->e164)->toBe($e164);
})->with([
    ['077 123 4567', '+94771234567'],
    ['+94 77 123 4567', '+94771234567'],
    ['0094-77-123-4567', '+94771234567'],
    ['94771234567', '+94771234567'],
    ['(078) 123 4567', '+94781234567'],
    ['079 123 4567', null],       // 079 is not a mobile range (06 §2)
    ['011 234 5678', null],       // a fixed line
    ['+44 7700 900123', null],    // not Sri Lankan
    ['077 123 456', null],
]);

it('signs a new person in: a code by WhatsApp, then a session for the website and a new account', function (): void {
    askForCode()->assertOk()->assertJsonPath('data', [
        'channel' => 'whatsapp', 'phone' => '077 123 4567', 'code_length' => 6, 'expires_in' => 300, 'resend_in' => 30,
    ]);

    expect(ArrayDriver::$sent)->toHaveCount(1)
        ->and(ArrayDriver::$sent[0]['channel'])->toBe('whatsapp')
        ->and(OtpChallenge::query()->sole()->code_hash)->not->toContain(lastCodeSentTo('+94771234567'));

    $response = enterCode(lastCodeSentTo('+94771234567'))->assertOk();
    expect($response->json('data.new'))->toBeTrue()
        ->and($response->json('data.token'))->toBeNull()
        ->and($response->json('data.user.phone'))->toBe('077 123 4567')
        ->and($response->json('data.user.locale'))->toBe('en')
        ->and(strlen((string) $response->json('data.user.id')))->toBe(26); // a ULID, never the row id

    $this->withHeaders(WEBSITE)->getJson('/api/v1/me')->assertOk()->assertJsonPath('data.phone', '077 123 4567');

    $user = User::query()->sole();
    expect($user->phones()->sole()->verified_via)->toBe('whatsapp')
        ->and(AuditEntry::query()->orderBy('id')->pluck('action')->all())->toBe(['identity.member.created', 'identity.member.signed_in']);
});

it('signs an existing member back in, and gives an app a token instead of a session', function (): void {
    $member = User::factory()->withPhone('+94771234567')->create();

    askForCode('+94771234567', headers: [])->assertOk();
    $response = enterCode(lastCodeSentTo('+94771234567'), extra: ['device_name' => 'Pixel 8'], headers: [])->assertOk();

    expect($response->json('data.new'))->toBeFalse()
        ->and($response->json('data.user.id'))->toBe($member->public_id)
        ->and($member->tokens()->sole()->name)->toBe('Pixel 8');
    $this->withToken((string) $response->json('data.token'))->getJson('/api/v1/me')->assertOk();
});

it('falls back to SMS when WhatsApp fails, and sends by SMS when asked', function (): void {
    ArrayDriver::$failing = ['whatsapp'];
    askForCode()->assertOk()->assertJsonPath('data.channel', 'sms');

    ArrayDriver::$failing = [];
    $this->travel(31)->seconds();
    askForCode(extra: ['channel' => 'sms'])->assertOk()->assertJsonPath('data.channel', 'sms');

    expect(collect(ArrayDriver::$sent)->pluck('channel')->all())->toBe(['sms', 'sms']);
});

it('follows the kill switches of each channel', function (): void {
    app(Features::class)->set('otp_whatsapp', false, 1, 'WhatsApp provider outage');
    askForCode()->assertOk()->assertJsonPath('data.channel', 'sms');

    app(Features::class)->set('otp_sms', false, 1, 'SMS pumping attack');
    $this->travel(31)->seconds();
    askForCode()->assertStatus(503)->assertJsonPath('error.code', 'feature_off');
});

it('says when no channel could deliver, and keeps no code', function (): void {
    ArrayDriver::$failing = ['whatsapp', 'sms'];

    askForCode()->assertStatus(503)->assertJsonPath('error.code', 'otp_not_sent');
    expect(OtpChallenge::query()->count())->toBe(0);
});

it('waits 30 seconds, then 60, then 5 minutes between codes, and only the newest works', function (): void {
    $this->freezeTime();
    askForCode()->assertOk();
    $first = lastCodeSentTo('+94771234567');

    askForCode()->assertStatus(429)->assertJsonPath('error.retry_after', 30)
        ->assertJsonPath('error.message', 'A new code can be sent soon. Try again in 30 seconds.');
    $this->travel(30)->seconds();
    askForCode()->assertOk()->assertJsonPath('data.resend_in', 60);
    $this->travel(60)->seconds();
    askForCode()->assertOk()->assertJsonPath('data.resend_in', 300);
    $this->travel(299)->seconds();
    askForCode()->assertStatus(429)->assertJsonPath('error.retry_after', 1);

    enterCode($first)->assertStatus(422)->assertJsonPath('error.code', 'otp_wrong'); // replaced by a newer code
    enterCode(lastCodeSentTo('+94771234567'))->assertOk();
});

it('allows three tries, then a 10-minute wait, in the person\'s language', function (): void {
    $this->freezeTime();
    askForCode()->assertOk();
    $right = lastCodeSentTo('+94771234567');
    $wrong = $right === '000000' ? '111111' : '000000';

    enterCode($wrong)->assertStatus(422)->assertJsonPath('error.code', 'otp_wrong')
        ->assertJsonPath('error.fields.code.0', 'That code is not right. 2 tries left.');
    enterCode($wrong, headers: [...WEBSITE, 'X-Locale' => 'ta'])->assertJsonPath('error.fields.code.0', 'அந்தக் குறியீடு சரியில்லை. இன்னும் ஒரு முயற்சி உள்ளது.');
    enterCode($wrong, headers: [...WEBSITE, 'X-Locale' => 'en'])->assertJsonPath('error.fields.code.0', 'That code is not right. Wait 10 minutes, then ask for a new code.');

    enterCode($right)->assertStatus(429)->assertJsonPath('error.retry_after', 600); // even the right code now
    expect(AuditEntry::query()->where('action', 'identity.otp.locked')->count())->toBe(1);

    $this->travel(601)->seconds();
    enterCode($right)->assertStatus(410); // that code is dead: ask for a new one
    askForCode()->assertOk();
    enterCode(lastCodeSentTo('+94771234567'))->assertOk();
});

it('lets a code work once, for five minutes', function (): void {
    askForCode()->assertOk();
    $code = lastCodeSentTo('+94771234567');
    $this->travel(301)->seconds();
    enterCode($code)->assertStatus(410);

    askForCode()->assertOk();
    $code = lastCodeSentTo('+94771234567');
    enterCode($code)->assertOk();
    enterCode($code)->assertStatus(410);
});

it('refuses bad numbers, failed bot checks and closed accounts', function (): void {
    askForCode('011 234 5678')->assertUnprocessable()->assertJsonPath('error.code', 'invalid_phone')
        ->assertJsonPath('error.fields.phone.0', 'Enter a Sri Lankan mobile number, such as 077 123 4567.');

    app()->instance(BotCheck::class, new class implements BotCheck
    {
        public function passes(?string $token, ?string $ip): bool
        {
            return $token === 'good';
        }
    });
    askForCode(extra: ['bot_token' => 'bad'])->assertUnprocessable()->assertJsonPath('error.code', 'bot_check_failed');
    expect(ArrayDriver::$sent)->toBe([]);

    User::factory()->withPhone('+94771234567')->suspended()->create();
    askForCode(extra: ['bot_token' => 'good'])->assertOk();
    enterCode(lastCodeSentTo('+94771234567'))->assertForbidden()->assertJsonPath('error.code', 'account_closed');
    $this->withHeaders(WEBSITE)->getJson('/api/v1/me')->assertUnauthorized();
});

it('caps codes per number each hour', function (): void {
    foreach (range(1, 5) as $i) {
        askForCode()->assertOk();
        $this->travel(301)->seconds();
    }

    askForCode()->assertStatus(429)->assertJsonPath('error.message', fn (string $m) => str_starts_with($m, 'Too many codes have been sent to this number or address.'));
});

it('writes the code in the language of the request, and logs every send', function (): void {
    askForCode(headers: [...WEBSITE, 'X-Locale' => 'si'])->assertOk();

    expect(ArrayDriver::$sent[0]['text'])->toStartWith('මාකටේකා කේතය ')
        ->and(OutboundMessageLog::query()->sole()->template)->toBe('otp')
        ->and(OtpChallenge::query()->sole()->cost_minor)->toBe(60);

    enterCode(lastCodeSentTo('+94771234567'), headers: [...WEBSITE, 'X-Locale' => 'si'])->assertOk()->assertJsonPath('data.user.locale', 'si');
    expect(UserPhone::query()->sole()->is_primary)->toBeTrue();
});

it('lets a number have one active owner at a time, in the database itself', function (): void {
    $first = User::factory()->withPhone('+94771234567')->create();
    $second = User::factory()->create();

    expect(fn () => UserPhone::query()->create(['user_id' => $second->id, 'e164' => '+94771234567']))
        ->toThrow(QueryException::class);

    // Released (the owner gave it up), the number can be someone else's.
    UserPhone::query()->where('user_id', $first->id)->update(['released_at' => now()]);
    expect(UserPhone::query()->create(['user_id' => $second->id, 'e164' => '+94771234567'])->exists)->toBeTrue();
});
