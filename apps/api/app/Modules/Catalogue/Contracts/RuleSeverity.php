<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Contracts;

/**
 * How serious breaking a rule is (data/policy MODERATION.md §4): minor (no strike), major (a
 * strike for 180 days), severe (the account is suspended at once, pending a second review).
 */
enum RuleSeverity: string
{
    case Minor = 'minor';
    case Major = 'major';
    case Severe = 'severe';
}
