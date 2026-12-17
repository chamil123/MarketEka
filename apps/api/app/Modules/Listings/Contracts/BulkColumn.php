<?php

declare(strict_types=1);

namespace App\Modules\Listings\Contracts;

/**
 * One column of a stock file (K-5-06, LST-12): its key (the heading of the column), its name in
 * the reader's language, whether a row must fill it, and what a cell may hold.
 *
 * `kind`: text, number, year, choice (one of `choices`), choices (several, separated by ";"),
 * yes_no, date (2026-12-31), price ("4850000", "48.5 lakhs") or place (a district's or a town's
 * name). `choices` lists the first names a cell may hold, `more_choices` how many more there are;
 * `units` the units a number may be followed by ("2 acres"), the first being the one assumed.
 */
final readonly class BulkColumn
{
    /**
     * @param  list<string>  $choices
     * @param  list<string>  $units
     */
    public function __construct(
        public string $key,
        public string $label,
        public bool $required,
        public string $kind,
        public array $choices = [],
        public int $moreChoices = 0,
        public array $units = [],
    ) {}
}
