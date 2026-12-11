<?php

declare(strict_types=1);

namespace App\Modules\Trust\Contracts;

/**
 * Where an appeal is (K-2-19): waiting for a different staff member; upheld (the decision stands,
 * with a sentence why); overturned (the ad went live); withdrawn (the seller fixed or deleted the
 * ad first, or a second look already undid the decision).
 */
enum AppealStatus: string
{
    case Open = 'open';
    case Upheld = 'upheld';
    case Overturned = 'overturned';
    case Withdrawn = 'withdrawn';
}
