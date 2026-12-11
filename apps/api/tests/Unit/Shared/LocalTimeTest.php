<?php

declare(strict_types=1);

use App\Shared\I18n\Locale;
use App\Shared\Time\LocalTime;
use Carbon\CarbonImmutable;

// 24 Jan 2027, 20:00 UTC is already 25 Jan in Colombo (UTC+05:30).
$moment = CarbonImmutable::parse('2027-01-24 20:00:00', 'UTC');

it('shows dates in the market time zone and the reader\'s language', function (Locale $locale, string $expected) use ($moment): void {
    expect(LocalTime::date($moment, $locale, 'Asia/Colombo'))->toBe($expected);
})->with([
    [Locale::English, '25 Jan 2027'],
    [Locale::Sinhala, '2027 ජන 25'],
    [Locale::Tamil, '25 ஜன., 2027'],
]);

it('converts to local wall-clock time', function () use ($moment): void {
    expect(LocalTime::in($moment, 'Asia/Colombo')->format('Y-m-d H:i'))->toBe('2027-01-25 01:30');
});

it('says how long ago something happened, in each language', function (Locale $locale, string $expected): void {
    $now = CarbonImmutable::parse('2026-11-27 08:00:00', 'UTC');

    expect(LocalTime::relative($now->subHours(2), $locale, $now))->toBe($expected);
})->with([
    [Locale::English, '2 hours ago'],
    [Locale::Sinhala, 'පැය 2 කට පෙර'],
    [Locale::Tamil, '2 மணி நேரம் முன்'],
]);
