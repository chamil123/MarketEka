<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Contracts;

/**
 * How new ads in a category are reviewed (07 §6).
 */
enum ReviewMode: string
{
    case RiskBased = 'risk_based';
    case AlwaysManual = 'always_manual';
    // Prohibited: ads cannot be posted (firearms).
    case Blocked = 'blocked';
}
