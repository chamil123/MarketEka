<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Contracts;

/**
 * One screening term: the published rule it hints at, how it is written, and the term itself
 * (lower case when in Latin letters).
 */
final readonly class ScreeningTermData
{
    /**
     * @param  string  $lang  en (English), latn (romanised Sinhala or Tamil), si, ta
     */
    public function __construct(
        public string $ruleCode,
        public string $lang,
        public string $term,
    ) {}
}
