<?php

declare(strict_types=1);

use App\Modules\Search\Actions\SearchKey;

/**
 * The romanised search key (K-3-03). The expected keys are the Phase 0 spike's own output
 * (spikes/search/lib/normalize.mjs, run on the same strings), so the port changes nothing that
 * the spike measured.
 */
it('gives the spike\'s key for Sinhala, Tamil, English and romanised text', function (string $text, string $key): void {
    expect(SearchKey::of($text))->toBe($key);
})->with([
    ['වාහන', 'vahana'],
    ['wahana', 'vahana'],
    ['vahana', 'vahana'],
    ["ශ්\u{200D}රී ලංකා", 'sri lanka'],
    ['ශ්රී ලංකා', 'sri lanka'],
    ['කාර්', 'kar'],
    ['கார்', 'kar'],
    ['வாகனம்', 'vakanam'],
    ['Toyota Axio 2018', 'toyota axio 2018'],
    ['Thoyota Prius', 'toyota prius'],
    ['කොළඹ', 'kolamba'],
    ['கொழும்பு', 'kolumpu'],
    ['ජංගම දුරකථන', 'jangama durakatana'],
    ['கைபேசி', 'kaipesi'],
    ['Bhoomi Dhaham', 'bomi daham'],
    ['වෑන් එකක්', 'vaen ekak'],
    ['லொறி', 'lori'],
    ['ගෙවල් කුලියට', 'geval kuliyata'],
    ['ஃபோன்', 'pon'],
    ['නිවාස', 'nivasa'],
]);

it('lets the three spellings of one word meet, in any script', function (): void {
    expect(SearchKey::of('වාහන'))->toBe(SearchKey::of('WAHANA'))->toBe(SearchKey::of('vaahana'))
        ->and(SearchKey::of('කාර්'))->toBe(SearchKey::of('கார்'));
});

it('applies the stored-text policy first: one form of a letter, no invisible characters, tidy spaces', function (): void {
    // ො typed as two signs (ෙ + ා) is the same letter after NFC.
    expect(SearchKey::of("ක\u{0DD9}\u{0DCF}ළඹ"))->toBe('kolamba')
        ->and(SearchKey::of("Toyota\u{200B}  Axio\n2018\u{00A0}"))->toBe('toyota axio 2018')
        ->and(SearchKey::of(''))->toBe('');
});

it('keeps numbers and model codes, and drops marks it has no letter for', function (): void {
    expect(SearchKey::of('KDH 201 van 2015'))->toBe('kd 201 van 2015')
        ->and(SearchKey::romanise('ஃ'))->toBe('')
        ->and(SearchKey::foldLatin('Whatsapp Phone'))->toBe('vatsap fone');
});
