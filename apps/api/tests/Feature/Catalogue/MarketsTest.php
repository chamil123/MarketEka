<?php

declare(strict_types=1);

use App\Modules\Catalogue\Contracts\Markets;
use App\Shared\I18n\Locale;

it('serves Sri Lanka by default, in rupees and Colombo time', function (): void {
    $market = app(Markets::class)->default();

    expect($market->code)->toBe('lk')
        ->and($market->currency->code)->toBe('LKR')
        ->and($market->timezone)->toBe('Asia/Colombo')
        ->and($market->locales)->toBe([Locale::English, Locale::Sinhala, Locale::Tamil])
        ->and($market->name(Locale::Sinhala))->toBe('ශ්‍රී ලංකාව')
        ->and($market->name(Locale::Tamil))->toBe('இலங்கை');
});

it('finds no market that does not exist', function (): void {
    expect(app(Markets::class)->find('in'))->toBeNull();
});

it('tells clients about the market in their language', function (): void {
    $this->getJson('/api/v1/meta', ['X-Locale' => 'ta'])
        ->assertOk()
        ->assertJsonPath('data.market', [
            'code' => 'lk',
            'name' => 'இலங்கை',
            'currency' => 'LKR',
            'timezone' => 'Asia/Colombo',
            'default_locale' => 'en',
        ]);
});

it('stores times in UTC', function (): void {
    expect(config('app.timezone'))->toBe('UTC');
});
