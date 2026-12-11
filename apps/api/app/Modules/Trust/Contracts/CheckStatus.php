<?php

declare(strict_types=1);

namespace App\Modules\Trust\Contracts;

/**
 * Where a second look is: open; confirmed (the decision was right); reversed (a removal undone, or
 * a sampled ad removed); closed (the ad moved on first: fixed, appealed, sold or deleted).
 */
enum CheckStatus: string
{
    case Open = 'open';
    case Confirmed = 'confirmed';
    case Reversed = 'reversed';
    case Closed = 'closed';
}
