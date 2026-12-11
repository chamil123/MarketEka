<?php

declare(strict_types=1);

use App\Modules\Identity\Contracts\DeviceKind;
use App\Modules\Identity\Models\MemberSession;
use App\Modules\Identity\Models\User;
use App\Modules\Notifications\Channels\ArrayDriver;
use App\Shared\Audit\AuditEntry;
use App\Shared\Features\Features;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Members' devices (K-1-14, TRS-11, 12 §1.3): a list of signed-in devices, signing one or all
 * others out, an alert to the phone when a new device signs in, and a fresh code before
 * sensitive changes.
 */
const CHROME_ANDROID = 'Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Mobile Safari/537.36';

function otherDevice(User $user, DeviceKind $kind = DeviceKind::Web, ?int $tokenId = null, string $label = 'Safari · iPhone'): MemberSession
{
    return MemberSession::query()->create([
        'user_id' => $user->id, 'kind' => $kind, 'token_id' => $tokenId, 'device_hash' => hash('sha256', $label),
        'device_label' => $label, 'ip' => '203.0.113.9', 'created_at' => now()->subDay(), 'last_active_at' => now()->subHour(),
    ]);
}

function newSignInAlerts(): array
{
    return array_values(array_filter(ArrayDriver::$sent, fn (array $m): bool => str_contains($m['text'], 'New sign-in')));
}

it('lists the member\'s devices, this one first and marked', function (): void {
    signInMemberByCode(headers: ['User-Agent' => CHROME_ANDROID])->assertOk();
    $user = User::query()->sole();
    otherDevice($user);
    otherDevice($user, label: 'Old laptop')->forceFill(['revoked_at' => now()])->save();

    $this->withHeaders(fromWebsite(['User-Agent' => CHROME_ANDROID]))->getJson('/api/v1/me/sessions')->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.device', 'Chrome · Android')
        ->assertJsonPath('data.0.kind', 'web')
        ->assertJsonPath('data.0.current', true)
        ->assertJsonPath('data.1.device', 'Safari · iPhone')
        ->assertJsonPath('data.1.current', false);
});

it('signs another device out: an app loses its token, a browser is signed out at its next request', function (): void {
    signInMemberByCode()->assertOk();
    $user = User::query()->sole();
    $token = $user->createToken('Galaxy A15');
    $app = otherDevice($user, DeviceKind::App, (int) $token->accessToken->getKey(), 'Galaxy A15');
    $browser = otherDevice($user);

    $this->withHeaders(fromWebsite())->deleteJson("/api/v1/me/sessions/{$app->public_id}")->assertNoContent();
    expect(PersonalAccessToken::query()->count())->toBe(0)
        ->and($app->fresh()?->revoked_at)->not->toBeNull();

    $this->withHeaders(fromWebsite())->deleteJson("/api/v1/me/sessions/{$browser->public_id}")->assertNoContent();
    $this->withHeaders(fromWebsite())->deleteJson("/api/v1/me/sessions/{$browser->public_id}")->assertNotFound();

    $current = MemberSession::query()->whereNull('revoked_at')->sole();
    $this->withHeaders(fromWebsite())->deleteJson("/api/v1/me/sessions/{$current->public_id}")
        ->assertStatus(409)->assertJsonPath('error.code', 'current_device');
    expect(AuditEntry::query()->where('action', 'identity.session.ended')->count())->toBe(2);
});

it('signs out every other device at once, and keeps this one', function (): void {
    signInMemberByCode()->assertOk();
    $user = User::query()->sole();
    otherDevice($user);
    otherDevice($user, DeviceKind::App, (int) $user->createToken('Pixel')->accessToken->getKey(), 'Pixel');

    $this->withHeaders(fromWebsite())->postJson('/api/v1/me/sessions/end-others')->assertOk()->assertJsonPath('data.ended', 2);
    $this->withHeaders(fromWebsite())->getJson('/api/v1/me/sessions')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.current', true);
    expect(PersonalAccessToken::query()->count())->toBe(0);
});

it('ends a website session that was signed out from another device', function (): void {
    // The browser sends its session cookie back, as browsers do (JSON test requests need withCredentials).
    $session = (string) signInMemberByCode()->assertOk()->getCookie('marketeka_session')?->getValue();
    $this->withCredentials()->withCookie('marketeka_session', $session);
    $this->withHeaders(fromWebsite())->getJson('/api/v1/me')->assertOk();

    MemberSession::query()->sole()->forceFill(['revoked_at' => now()])->save();

    $response = $this->withHeaders(fromWebsite())->getJson('/api/v1/me')->assertUnauthorized();
    // That session is gone from the store, and the browser is given a new, empty one.
    expect(app('session')->driver()->getHandler()->read($session))->toBe('')
        ->and($response->getCookie('marketeka_session')?->getValue())->not->toBe($session);
});

it('alerts the phone when a member signs in on a device they never used, and only then', function (): void {
    // A new account, and its first device: no alert.
    $first = signInMemberByCode()->assertOk();
    $browser = $first->getCookie('marketeka_device')?->getValue();
    expect($browser)->not->toBeNull()->and(newSignInAlerts())->toBe([]);

    // The same browser again: no alert. (JSON test requests send cookies only withCredentials.)
    $this->withCredentials()->withCookie('marketeka_device', (string) $browser);
    $this->travel(31)->seconds();
    signInMemberByCode()->assertOk();
    expect(newSignInAlerts())->toBe([]);

    // Another browser: an alert by WhatsApp, in the member's language, with no link.
    $this->withCookie('marketeka_device', '');
    $this->travel(61)->seconds();
    signInMemberByCode(headers: ['User-Agent' => CHROME_ANDROID])->assertOk();
    expect(newSignInAlerts())->toHaveCount(1)
        ->and(newSignInAlerts()[0]['channel'])->toBe('whatsapp')
        ->and(newSignInAlerts()[0]['text'])->toStartWith('New sign-in to your Marketeka account: Chrome · Android, ')
        ->and(AuditEntry::query()->where('action', 'identity.member.new_device')->count())->toBe(1);
});

it('alerts for a new app too, and can be switched off', function (): void {
    signInMemberByCode()->assertOk();

    $this->travel(31)->seconds();
    signInMemberByCode(extra: ['device_name' => 'Pixel 8', 'device_id' => 'app-1'], website: false)->assertOk();
    expect(newSignInAlerts())->toHaveCount(1)
        ->and(MemberSession::query()->where('kind', 'app')->sole()->device_label)->toBe('Pixel 8');

    app(Features::class)->set('new_device_alerts', false, 1, 'WhatsApp provider outage');
    $this->travel(61)->seconds();
    signInMemberByCode(extra: ['device_name' => 'Tab S9', 'device_id' => 'app-2'], website: false)->assertOk();
    expect(newSignInAlerts())->toHaveCount(1)
        ->and(AuditEntry::query()->where('action', 'identity.member.new_device')->count())->toBe(2); // still recorded
});

it('asks for a fresh code before a sensitive change, which then works for ten minutes', function (): void {
    Route::middleware(['api', 'auth:sanctum', 'member-session', 'recently-verified'])->post('/test/sensitive', fn () => response()->noContent());
    signInMemberByCode()->assertOk();

    $this->withHeaders(fromWebsite())->postJson('/test/sensitive')->assertForbidden()->assertJsonPath('error.code', 'reverification_required');

    $this->travel(31)->seconds();
    $this->withHeaders(fromWebsite())->postJson('/api/v1/me/verify-again')->assertOk()
        ->assertJsonPath('data.phone', '077 123 4567')
        ->assertJsonPath('data.channel', 'whatsapp');
    $code = lastCodeSentTo('+94771234567');
    $wrong = $code === '000000' ? '111111' : '000000';

    $this->withHeaders(fromWebsite())->postJson('/api/v1/me/verify-again/confirm', ['code' => $wrong])->assertUnprocessable();
    $this->withHeaders(fromWebsite())->postJson('/api/v1/me/verify-again/confirm', ['code' => $code])->assertOk()
        ->assertJsonStructure(['data' => ['verified_until']]);
    $this->withHeaders(fromWebsite())->postJson('/test/sensitive')->assertNoContent();

    $this->travel(11)->minutes();
    $this->withHeaders(fromWebsite())->postJson('/test/sensitive')->assertForbidden();
});

it('never lets a sign-in code confirm a sensitive change', function (): void {
    signInMemberByCode()->assertOk();
    $this->travel(31)->seconds();
    // A sign-in code, sent and not used.
    $this->withHeaders(fromWebsite())->postJson('/api/v1/auth/otp', ['phone' => '+94771234567'])->assertOk();

    $this->withHeaders(fromWebsite())->postJson('/api/v1/me/verify-again/confirm', ['code' => lastCodeSentTo('+94771234567')])
        ->assertStatus(410)->assertJsonPath('error.code', 'otp_expired');
});

it('records a sign-out on the device list, and forgets devices 90 days after their last use', function (): void {
    signInMemberByCode()->assertOk();
    $this->withHeaders(fromWebsite())->postJson('/api/v1/auth/logout')->assertNoContent();
    expect(MemberSession::query()->sole()->revoked_at)->not->toBeNull();

    $this->travel(91)->days();
    $this->artisan('retention:run')->assertSuccessful();
    expect(MemberSession::query()->count())->toBe(0);
});
