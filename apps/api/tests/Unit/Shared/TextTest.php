<?php

declare(strict_types=1);

use App\Shared\I18n\Script;
use App\Shared\I18n\Text;

it('stores one form of a word however it was typed', function (): void {
    $nfd = Normalizer::normalize('Toyota Axio ශ්‍රී', Normalizer::FORM_D);

    expect(Text::normalize($nfd))->toBe(Normalizer::normalize('Toyota Axio ශ්‍රී', Normalizer::FORM_C));
});

it('keeps the zero-width joiner only after the Sinhala virama', function (): void {
    $sri = "ශ්\u{200D}රී";                 // ශ්‍රී: rakaransaya needs the joiner
    $tamil = "கடை\u{200D}";               // a stray joiner after Tamil text
    $latin = "Ax\u{200D}io";

    expect(Text::normalize($sri))->toBe($sri)
        ->and(Text::normalize($tamil))->toBe('கடை')
        ->and(Text::normalize($latin))->toBe('Axio');
});

it('removes invisible characters and tidies spaces', function (): void {
    $messy = "\u{FEFF}  Toyota\u{200B} \u{00A0}Axio\t 2017 \u{200E} ";

    expect(Text::normalize($messy))->toBe('Toyota Axio 2017')
        ->and(Text::normalize("Line one  \r\n\r\n\r\n\r\n  line two"))->toBe("Line one\n\nline two")
        ->and(Text::normalize("Line one\nline two", singleLine: true))->toBe('Line one line two');
});

it('counts and cuts by grapheme cluster, not code point', function (): void {
    $lanka = 'ශ්‍රී ලංකා';  // ICU clusters: ශ්‍ | රී | space | ලං | කා

    expect(Text::length($lanka))->toBe(5)
        ->and(mb_strlen($lanka))->toBe(10)
        ->and(Text::truncate('ශ්‍රී ලංකාව ගැන', 6))->toBe('ශ්‍රී ලංකා…')
        ->and(Text::truncate('short', 10))->toBe('short');
});

it('never cuts a Sinhala conjunct in half', function (): void {
    // clusters: අ | ලු | ත් | space | ව්‍ | යා | පා | ර — keeping 5 would end on ව්‍
    expect(Text::truncate('අලුත් ව්‍යාපාර', 6))->toBe('අලුත්…')
        ->and(Text::truncate('ශ්‍රී ලංකාව', 2))->toBe('…');
});

it('tells which script a text is written in', function (string $text, Script $script): void {
    expect(Text::script($text))->toBe($script);
})->with([
    ['Toyota Axio 2017', Script::Latin],
    ['ටොයොටා ඇක්සියෝ විකිණීමට', Script::Sinhala],
    ['கார் விற்பனைக்கு', Script::Tamil],
    ['Toyota Axio 2017 කාර් එක විකිණීමට ඉක්මනින්', Script::Mixed],
    ['Toyota Axio 2017 for sale ලක්ෂ', Script::Latin],
    ['12345 !!!', Script::None],
]);
