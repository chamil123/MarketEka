<?php

declare(strict_types=1);

use App\Shared\Limits\Limits;
use App\Shared\Limits\TooManyAttempts;
use Illuminate\Http\Request;

/**
 * The rate-limit framework (K-1-15, 12 §1.5): limits are configuration, counted in the cache, and
 * refused with a message that says why and when to try again, in the person's language.
 */
function requestFrom(string $ip): Request
{
    return Request::create('/', 'POST', server: ['REMOTE_ADDR' => $ip]);
}

it('limits every API request per address, and refuses in the ApiError format with retry_after', function (): void {
    $this->freezeTime(); // so the wait in the message is exact
    config(['limits.limits.api' => [['max' => 3, 'per' => 60, 'by' => 'ip']]]);

    foreach (range(1, 3) as $_) {
        $this->getJson('/api/v1/meta')->assertOk();
    }
    $refused = $this->getJson('/api/v1/meta', ['X-Locale' => 'si'])->assertStatus(429);

    expect($refused->json('error.code'))->toBe('too_many_requests')
        ->and($refused->json('error.retry_after'))->toBeGreaterThan(0)->toBeLessThanOrEqual(60)
        ->and($refused->json('error.message'))->toBe('ඔබේ සම්බන්ධතාවයෙන් ඉල්ලීම් වැඩියි. විනාඩි 1 කින් නැවත උත්සාහ කරන්න.')
        ->and((int) $refused->headers->get('Retry-After'))->toBe($refused->json('error.retry_after'));

    // Another address is not affected.
    $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.9'])->getJson('/api/v1/meta')->assertOk();
});

it('applies a route\'s own named limit', function (): void {
    $this->freezeTime(); // so the wait in the message is exact
    config(['limits.limits.form_check' => [['max' => 1, 'per' => 60, 'by' => 'ip']]]);
    $body = ['ad_type' => 'sell', 'values' => []];

    $this->postJson('/api/v1/categories/cars/form/check', $body)->assertOk();
    $this->postJson('/api/v1/categories/cars/form/check', $body)->assertStatus(429)
        ->assertJsonPath('error.message', 'Too many checks of this form. Try again in one minute.');
});

it('counts in code by subject and address, refuses before counting, and forgets after a success', function (): void {
    config(['limits.limits.reports' => [['max' => 2, 'per' => 3600, 'by' => ['subject', 'ip']], ['max' => 3, 'per' => 86_400, 'by' => 'ip']]]);
    $limits = app(Limits::class);
    $here = requestFrom('203.0.113.1');

    $limits->hit('reports', $here, 'Ad-1');
    $limits->hit('reports', $here, 'ad-1'); // the same subject, in any case
    expect(fn () => $limits->hit('reports', $here, 'ad-1'))->toThrow(TooManyAttempts::class)
        ->and($limits->remaining('reports', $here, 'ad-2'))->toBe(1); // the address-wide rule has 1 left

    $limits->hit('reports', $here, 'ad-2');
    expect(fn () => $limits->check('reports', $here, 'ad-3'))->toThrow(TooManyAttempts::class); // 3 a day from here

    $limits->clear('reports', $here, 'ad-1');
    expect(fn () => $limits->check('reports', requestFrom('203.0.113.2'), 'ad-1'))->not->toThrow(TooManyAttempts::class);

    $this->travel(86_401)->seconds();
    expect(fn () => $limits->hit('reports', $here, 'ad-3'))->not->toThrow(TooManyAttempts::class);
});

it('says how long to wait in words, in each language', function (): void {
    expect(Limits::message('reports', 30, 'en'))->toBe('You have sent as many reports as you can for today. Try again in 30 seconds.')
        ->and(Limits::message('reports', 61, 'en'))->toBe('You have sent as many reports as you can for today. Try again in 2 minutes.')
        ->and(Limits::message('phone_reveal', 3600 * 5, 'ta'))->toBe('இப்போதைக்குப் பார்க்கக்கூடிய தொலைபேசி எண்களை நீங்கள் பார்த்துவிட்டீர்கள். 5 மணி நேரத்தில் மீண்டும் முயற்சிக்கவும்.')
        ->and(Limits::message('phone_reveal', 86_400 * 2, 'si'))->toBe('දැනට බැලිය හැකි දුරකථන අංක ගණන ඔබ බලා ඇත. දින 2 කින් නැවත උත්සාහ කරන්න.')
        ->and(Limits::message('no_such_limit_message', 1, 'en'))->toBe('Too many attempts. Try again in one second.');
});

it('chooses the unit after rounding up, so a wait just under an hour or a day reads as one', function (int $seconds, string $wait): void {
    // A refusal is worded a moment after the limit was hit, so an hour's wait arrives as 3,599 s.
    expect(Limits::message('no_such_limit_message', $seconds, 'en'))->toBe("Too many attempts. Try again in {$wait}.");
})->with([
    [59, '59 seconds'],
    [60, 'one minute'],
    [3540, '59 minutes'],
    [3541, 'one hour'],
    [3599, 'one hour'],
    [3600, 'one hour'],
    [3601, '2 hours'],
    [86_399, 'one day'],
    [86_401, '2 days'],
]);

it('refuses a limit that is not configured', function (): void {
    expect(fn () => app(Limits::class)->hit('made_up', requestFrom('203.0.113.1')))->toThrow(InvalidArgumentException::class);
});

it('has a message in every language for every configured limit', function (): void {
    foreach (array_keys((array) config('limits.limits')) as $name) {
        foreach (['en', 'si', 'ta'] as $locale) {
            expect(__("limits.{$name}", [], $locale))->not->toBe("limits.{$name}", "limits.{$name} has no {$locale} message");
        }
    }
});
