<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Contracts;

/**
 * The words that hold an ad for a person to read (K-2-17, data/policy): for the risk rules. A term
 * only holds an ad; staff decide (MODERATION.md §2: "bullet" can be a Royal Enfield).
 */
interface ScreeningTerms
{
    /**
     * Terms in force.
     *
     * @return list<ScreeningTermData>
     */
    public function active(): array;
}
