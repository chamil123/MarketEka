<?php

declare(strict_types=1);

use App\Modules\Catalogue\Contracts\ScreeningTermData;
use App\Modules\Trust\Actions\TextScreen;

/**
 * Screening terms in a seller's text (K-2-17): whole words in English and romanised Sinhala or
 * Tamil, the start of a word in Sinhala and Tamil script. A find only holds an ad for a person.
 */
function termsFound(string $text, ScreeningTermData ...$terms): array
{
    return array_map(static fn (array $found): array => [$found['term']->term, $found['match']], TextScreen::terms($text, $terms));
}

it('finds an English term as a whole word or phrase, in any case, with its plural', function (): void {
    $gun = new ScreeningTermData('P01', 'en', 'gun');
    $advance = new ScreeningTermData('F02', 'en', 'pay advance');

    expect(termsFound('Selling my GUN', $gun))->toBe([['gun', 'GUN']])
        ->and(termsFound('Two guns, licensed', $gun))->toBe([['gun', 'guns']])
        ->and(termsFound('Please pay   advance to book', $advance))->toBe([['pay advance', 'pay advance']])
        ->and(termsFound('Gunasekara Motors, begun in 1990, shotgun-free', $gun))->toBe([]);
});

it('finds a romanised term with a common ending, but not inside a longer name', function (): void {
    $gun = new ScreeningTermData('P01', 'latn', 'thuwakku');
    $loan = new ScreeningTermData('P08', 'latn', 'naya');

    expect(termsFound('Thuwakkuwa vikunanu', $gun))->toBe([['thuwakku', 'Thuwakkuwa']])
        ->and(termsFound('naya ganna puluwan', $loan))->toBe([['naya', 'naya']])
        ->and(termsFound('Nayak denna puluwan', $loan))->toBe([['naya', 'Nayak']])
        ->and(termsFound('Nayana Road, Kandy', $loan))->toBe([]);
});

it('finds a Sinhala or Tamil term at the start of a word, with the endings the language adds', function (): void {
    $sinhala = new ScreeningTermData('P01', 'si', 'තුවක්කු');
    $tamil = new ScreeningTermData('P01', 'ta', 'துப்பாக்கி');

    expect(termsFound('තුවක්කුවක් විකිණීමට ඇත', $sinhala))->toBe([['තුවක්කු', 'තුවක්කු']])
        ->and(termsFound('துப்பாக்கியை விற்க', $tamil))->toBe([['துப்பாக்கி', 'துப்பாக்கி']])
        // Not from the middle of another word.
        ->and(termsFound('කැතුවක්කු', $sinhala))->toBe([])
        ->and(termsFound('கைத்துப்பாக்கி', $tamil))->toBe([]);
});

it('reports each term once, in the order of the list', function (): void {
    $found = termsFound('A rifle, an air rifle, and another rifle', new ScreeningTermData('P01', 'en', 'air rifle'), new ScreeningTermData('P01', 'en', 'rifle'));

    expect($found)->toBe([['air rifle', 'air rifle'], ['rifle', 'rifle']]);
});
