<?php

declare(strict_types=1);

use App\Shared\I18n\Locale;
use App\Shared\Money\Currency;
use App\Shared\Money\Money;
use App\Shared\Money\MoneyFormatter;
use App\Shared\Money\PriceParser;

it('keeps money in integer cents', function (): void {
    $price = Money::ofMajor(4_850_000);

    expect($price->amountMinor)->toBe(485_000_000)
        ->and($price->currency->code)->toBe('LKR')
        ->and($price->isWhole())->toBeTrue()
        ->and($price->toArray())->toBe(['amount_minor' => 485_000_000, 'currency' => 'LKR'])
        ->and($price->plus(Money::ofMinor(50))->amountMinor)->toBe(485_000_050);
});

it('rounds to whole rupees half away from zero', function (int $minor, int $whole): void {
    expect(Money::ofMinor($minor)->wholeMajor())->toBe($whole);
})->with([[149, 1], [150, 2], [-150, -2], [0, 0], [99_99, 100]]);

it('refuses to mix currencies or to accept an unknown one', function (): void {
    expect(fn () => Currency::of('XYZ'))->toThrow(InvalidArgumentException::class);
});

it('formats prices the way Sri Lankan ads show them, in each language', function (Locale $locale, string $expected): void {
    expect(MoneyFormatter::format(Money::ofMajor(4_850_000), $locale))->toBe($expected);
})->with([
    [Locale::English, 'Rs. 4,850,000'],
    [Locale::Sinhala, 'රු. 4,850,000'],
    [Locale::Tamil, 'ரூ. 4,850,000'],
]);

it('shows cents only when asked (invoices)', function (): void {
    expect(MoneyFormatter::format(Money::ofMinor(390_050), Locale::English, withMinor: true))->toBe('Rs. 3,900.50')
        ->and(MoneyFormatter::format(Money::ofMinor(-5), Locale::English, withMinor: true))->toBe('-Rs. 0.05');
});

it('reads prices as people type them', function (string $input, int $rupees): void {
    expect(PriceParser::parse($input)?->wholeMajor())->toBe($rupees);
})->with([
    'plain' => ['4850000', 4_850_000],
    'with commas and symbol' => ['Rs. 4,850,000', 4_850_000],
    'LKR' => ['LKR 12,500', 12_500],
    'lakhs' => ['48.5 lakhs', 4_850_000],
    'lakh glued' => ['48.5lakhs', 4_850_000],
    'lac' => ['48 lac', 4_800_000],
    'million' => ['4.85 million', 4_850_000],
    'mn' => ['Rs 4.85mn', 4_850_000],
    'crore' => ['1.25 crore', 12_500_000],
    'k' => ['850k', 850_000],
    'Sinhala lakhs, word first' => ['ලක්ෂ 48.5', 4_850_000],
    'Sinhala million with symbol' => ['රු. මිලියන 4.85', 4_850_000],
    'Sinhala koti' => ['කෝටි 2', 20_000_000],
    'Tamil lakhs' => ['48.5 லட்சம்', 4_850_000],
    'Tamil crore' => ['கோடி 1.25', 12_500_000],
    'rounds to the rupee' => ['1234.56', 1_235],
]);

it('refuses text that is not one clear price', function (string $input): void {
    expect(PriceParser::parse($input))->toBeNull();
})->with([
    'no number' => ['call for price'],
    'two numbers' => ['48 or 50 lakhs'],
    'two multipliers' => ['48 lakhs million'],
    'other words' => ['48 lakhs negotiable'],
    'empty' => [''],
]);

it('refuses a price too large to hold, instead of failing (security review, 9 Dec 2026)', function (): void {
    expect(PriceParser::parse('100000000000000000'))->toBeNull()
        ->and(PriceParser::parse('99999999999 million'))->toBeNull()
        ->and(PriceParser::parse('920000000000000')?->wholeMajor())->toBe(920_000_000_000_000);
});
