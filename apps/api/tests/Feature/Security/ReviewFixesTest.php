<?php

declare(strict_types=1);

use App\Modules\Identity\Actions\DeviceLabel;
use App\Modules\Identity\Contracts\StaffRole;
use App\Modules\Identity\Database\Factories\StaffUserFactory;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Models\UserIdentity;
use App\Modules\Notifications\Channels\ArrayDriver;
use App\Shared\Audit\AuditEntry;
use App\Shared\Audit\AuditLog;
use App\Shared\I18n\Locale;
use App\Shared\Limits\Limits;
use App\Shared\Limits\TooManyAttempts;
use App\Shared\Messaging\Channel;
use App\Shared\Messaging\Notifier;
use App\Shared\Messaging\OutboundMessage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Page;

/**
 * Fixes from the security review of 9 Dec 2026 (docs/marketplace-research/SECURITY-REVIEW-2026-12.md),
 * each kept by a test here unless its module's own tests keep it (AddPhoneTest, EmailSignInTest,
 * FavouritesTest, FallbackTest, MoneyTest).
 */

/** Runs $read with environment variables set (null: unset), then puts them back. */
function withEnvironment(array $values, Closure $read): mixed
{
    $before = [];
    foreach ($values as $name => $value) {
        $before[$name] = [$_SERVER[$name] ?? null, $_ENV[$name] ?? null, getenv($name)];
        if ($value === null) {
            unset($_SERVER[$name], $_ENV[$name]);
            putenv($name);
        } else {
            $_SERVER[$name] = $_ENV[$name] = $value;
            putenv("{$name}={$value}");
        }
    }
    try {
        return $read();
    } finally {
        foreach ($before as $name => [$server, $env, $put]) {
            unset($_SERVER[$name], $_ENV[$name]);
            if ($server !== null) {
                $_SERVER[$name] = $server;
            }
            if ($env !== null) {
                $_ENV[$name] = $env;
            }
            putenv($put === false ? $name : "{$name}={$put}");
        }
    }
}

it('counts an attempt before refusing, so a burst cannot all pass one check', function (): void {
    config(['limits.limits.review_take' => [['max' => 2, 'per' => 60, 'by' => 'subject']]]);
    $limits = app(Limits::class);
    $request = Request::create('/');

    $limits->take('review_take', $request, 'x');
    $limits->take('review_take', $request, 'x');

    expect(fn () => $limits->take('review_take', $request, 'x'))->toThrow(TooManyAttempts::class);
});

it('lets the website server\'s keyed reads through the per-address limits, and only those', function (): void {
    $key = str_repeat('k', 40);
    config(['limits.limits.search' => [['max' => 2, 'per' => 60, 'by' => 'ip']], 'limits.website_key' => $key]);
    $search = fn (array $headers = []): int => $this->getJson('/api/v1/search', $headers)->status();

    // With the key: never counted, however many.
    expect(array_map(fn (): int => $search(['X-Site-Key' => $key]), range(1, 4)))->toBe([200, 200, 200, 200]);

    // Without it, or with a wrong one: counted by address.
    expect([$search(), $search(['X-Site-Key' => 'wrong']), $search()])->toBe([200, 200, 429]);

    // A key shorter than 32 characters exempts nothing.
    config(['limits.website_key' => 'short']);
    expect($search(['X-Site-Key' => 'short']))->toBe(429);
});

it('caps a staff member\'s authenticator codes by the hour, not only by the minute', function (): void {
    $staff = staffMember(StaffRole::Moderator);
    $right = totpNow();
    $wrong = $right === '000000' ? '111111' : '000000';

    // Ten wrong codes, each in a minute of its own: the per-minute rule never refuses them.
    foreach (range(1, 10) as $try) {
        $this->travel(61)->seconds();
        $this->post('/staff/sign-in', ['email' => $staff->email, 'password' => StaffUserFactory::PASSWORD])->assertRedirect('/staff/sign-in/code');
        $this->from('/staff/sign-in/code')->post('/staff/sign-in/code', ['code' => $wrong])->assertRedirect('/staff/sign-in/code');
    }

    // The eleventh in the hour is refused, even the right code.
    $this->travel(61)->seconds();
    $this->post('/staff/sign-in', ['email' => $staff->email, 'password' => StaffUserFactory::PASSWORD]);
    $this->from('/staff/sign-in/code')->post('/staff/sign-in/code', ['code' => totpNow()])->assertRedirect('/staff/sign-in/code');
    $this->get('/staff/sign-in/code')->assertInertia(fn (Page $page) => $page
        ->where('errors.code', fn (string $message): bool => str_starts_with($message, 'Too many wrong codes.')));
    expect(Auth::guard('staff')->check())->toBeFalse();
});

it('sends nothing in production through a driver that only writes to the log', function (): void {
    $this->app['env'] = 'production';
    try {
        $delivery = app(Notifier::class)->send(new OutboundMessage(Channel::Sms, '+94771234567', 'otp', ['code' => '482913'], Locale::English));
    } finally {
        $this->app['env'] = 'testing';
    }

    expect($delivery->sent)->toBeFalse()
        ->and($delivery->failure)->toBe('no_provider')
        ->and(ArrayDriver::$sent)->toBe([]);
});

it('refuses short links by SMS and WhatsApp too (BR11)', function (string $text): void {
    app('translator')->addLines(['messages.review_link' => $text], 'en', 'notifications');

    $delivery = app(Notifier::class)->send(new OutboundMessage(Channel::WhatsApp, '+94771234567', 'review_link', [], Locale::English));

    expect($delivery->failure)->toBe('contains_link')->and(ArrayDriver::$sent)->toBe([]);
})->with(['Verify at wa.me/94771234567', 'See bit.ly/3abcd', 'Join t.me/marketeka_help', 'Open marketeka.info']);

it('drops an app\'s device name that carries a link, number or address', function (): void {
    expect(DeviceLabel::fromAppName('  Pixel   8 '))->toBe('Pixel 8')
        ->and(DeviceLabel::fromAppName('Pixel. Verify: wa.me/94771234567 send code'))->toBe('')
        ->and(DeviceLabel::fromAppName('Call 077 123 4567'))->toBe('')
        ->and(DeviceLabel::fromAppName('help@example.com'))->toBe('')
        ->and(DeviceLabel::fromAppName('bit.ly/x'))->toBe('');
});

it('believes X-Forwarded-For only from the proxies set in TRUSTED_PROXIES, never from "*"', function (): void {
    Route::get('/test/ip', fn (Request $request) => response($request->ip()));
    $from = fn (string $address) => $this->withServerVariables(['REMOTE_ADDR' => $address])
        ->get('/test/ip', ['X-Forwarded-For' => '203.0.113.7'])->getContent();

    expect($from('10.0.0.9'))->toBe('10.0.0.9'); // none by default

    config(['app.trusted_proxies' => ['10.0.0.0/24']]);
    expect($from('10.0.0.9'))->toBe('203.0.113.7')
        ->and($from('198.51.100.1'))->toBe('198.51.100.1');

    config(['app.trusted_proxies' => ['*']]);
    expect($from('10.0.0.9'))->toBe('10.0.0.9');
});

it('reads trusted proxies from a comma-separated TRUSTED_PROXIES', function (): void {
    $config = withEnvironment(['TRUSTED_PROXIES' => ' 173.245.48.0/20, 10.0.0.5 ,'], fn () => require config_path('app.php'));

    expect($config['trusted_proxies'])->toBe(['173.245.48.0/20', '10.0.0.5']);
});

it('makes cookies Secure by default in production', function (): void {
    $unset = ['SESSION_SECURE_COOKIE' => null, 'STAFF_SESSION_SECURE_COOKIE' => null];

    $production = withEnvironment(['APP_ENV' => 'production', ...$unset], fn () => [require config_path('session.php'), require config_path('staff.php')]);
    $local = withEnvironment(['APP_ENV' => 'local', ...$unset], fn () => require config_path('session.php'));

    expect($production[0]['secure'])->toBeTrue()
        ->and($production[1]['session']['secure'])->toBeTrue()
        ->and($local['secure'])->toBeFalse();
});

it('refuses to empty the audit log or change it with multi-column increments', function (): void {
    app(AuditLog::class)->record('identity.otp.locked');

    expect(fn () => AuditEntry::query()->truncate())->toThrow(LogicException::class)
        ->and(fn () => AuditEntry::truncate())->toThrow(LogicException::class)
        ->and(fn () => AuditEntry::query()->incrementEach(['id' => 1]))->toThrow(LogicException::class)
        ->and(AuditEntry::query()->count())->toBe(1);
});

it('refuses a photo larger than the seller declared, before any worker reads it', function (): void {
    Storage::fake('media');
    signInMemberByCode()->assertOk();
    $draft = newDraft();
    $id = (string) addPhoto($draft, 1000)->assertCreated()->json('data.photo.id');
    Storage::disk('media')->put("incoming/{$id}", str_repeat('x', 5000)); // put straight on storage

    confirmPhoto($draft, $id)->assertStatus(413)->assertJsonPath('error.code', 'photo_too_large');
    expect(Storage::disk('media')->exists("incoming/{$id}"))->toBeFalse()
        ->and(photoRow($id)->status->value)->toBe('waiting');
});

it('drops a Google link when the member replaces the address it was made for', function (): void {
    $member = User::factory()->withPhone()->create(['email' => 'mine@gmail.com', 'email_verified_at' => now()]);
    UserIdentity::query()->create(['user_id' => $member->id, 'provider' => 'google', 'provider_uid' => 'google-sub-1']);
    signInMemberByCode()->assertOk();
    confirmItIsMe();

    $this->withHeaders(fromWebsite())->postJson('/api/v1/me/email', ['email' => 'new@example.com'])->assertOk();
    $this->withHeaders(fromWebsite())->postJson('/api/v1/me/email/verify', ['email' => 'new@example.com', 'code' => lastCodeSentTo('new@example.com')])->assertOk();

    expect(UserIdentity::query()->where('user_id', $member->id)->where('provider', 'google')->exists())->toBeFalse();
});

it('lets no site frame a back-office page, signed in or not', function (): void {
    $this->get('/staff/sign-in')->assertOk()
        ->assertHeader('X-Frame-Options', 'DENY')
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('Content-Security-Policy', "frame-ancestors 'none'; object-src 'none'; base-uri 'self'; form-action 'self'");
});
