<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Contracts;

/**
 * What breaking a rule leads to (data/policy MODERATION.md §3).
 */
enum RuleDecision: string
{
    /** The ad cannot be published: it is removed, and the seller may appeal once. */
    case Remove = 'remove';

    /** The seller can fix it: the ad goes back to them with the rule and a note. */
    case Return = 'return';

    /** A problem with the person, not the ad: an account action; the ad is removed. */
    case Account = 'account';
}
