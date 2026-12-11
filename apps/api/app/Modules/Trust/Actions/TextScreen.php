<?php

declare(strict_types=1);

namespace App\Modules\Trust\Actions;

use App\Modules\Catalogue\Contracts\ScreeningTermData;
use App\Shared\I18n\Terms;
use App\Shared\I18n\Text;

/**
 * Finds the policy pack's screening terms in a seller's text (K-2-17). It only finds; the rules
 * decide what a find means, and a find only holds an ad for a person.
 *
 * A term is matched as App\Shared\I18n\Terms says (the same matcher as the chat warnings, K-4-05):
 * English as whole words, romanised words with their endings, Sinhala and Tamil from the start
 * of a word.
 *
 * Phone numbers, e-mail addresses and links are found by the shared ContactDetails, the same
 * check the posting form uses.
 */
final class TextScreen
{
    /** Longest part of the text kept as what was found. */
    private const int MATCH_LENGTH = 60;

    /**
     * Screening terms in the text, at most once each.
     *
     * @param  list<ScreeningTermData>  $terms
     * @return list<array{term: ScreeningTermData, match: string}>
     */
    public static function terms(string $text, array $terms): array
    {
        $text = Text::normalize($text);
        $found = [];
        foreach ($terms as $term) {
            $match = Terms::find($text, $term->lang, $term->term);
            if ($match !== null) {
                $found[] = ['term' => $term, 'match' => Text::truncate(trim($match), self::MATCH_LENGTH)];
            }
        }

        return $found;
    }
}
