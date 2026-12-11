<?php

declare(strict_types=1);

namespace App\Modules\Listings\Contracts;

/**
 * Where a paid boost puts an ad (PAY-02, 13 §4.1; BR8: always labelled, in fixed slots). Billing
 * sells them; Listings keeps which ad has which, and until when, so search, the cards and the ad
 * page show them without asking Billing (K-6-06).
 *
 *   bump      the ad goes back to the top of the "newest" order once
 *   top       one of at most two labelled slots above the results of its category and district
 *   urgent    an "Urgent" label, and a filter
 *   featured  a labelled row on the home page and its category's page
 */
enum AdPlacement: string
{
    case Bump = 'bump';
    case Top = 'top';
    case Urgent = 'urgent';
    case Featured = 'featured';

    /** True when the placement lasts a time (top, urgent, featured); a bump happens once. */
    public function lasts(): bool
    {
        return $this !== self::Bump;
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $p): string => $p->value, self::cases());
    }
}
