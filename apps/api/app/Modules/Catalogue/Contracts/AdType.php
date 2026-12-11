<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Contracts;

/**
 * Kinds of ad (07 §2.1). Each category lists which it allows.
 */
enum AdType: string
{
    case Sell = 'sell';
    case Rent = 'rent';
    case Wanted = 'wanted';
    case Service = 'service';
    case Job = 'job';
}
