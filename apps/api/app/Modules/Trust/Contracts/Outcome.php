<?php

declare(strict_types=1);

namespace App\Modules\Trust\Contracts;

/** What a review decided (11 §8 `moderation_decisions.decision`). */
enum Outcome: string
{
    case Approve = 'approve';
    case Return = 'return';
    case Remove = 'remove';
}
