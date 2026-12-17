<?php

declare(strict_types=1);

namespace App\Modules\Trust\Contracts;

/** A seller's risk score in words (K-7-10); where each starts is config/risk.php `seller.bands`. */
enum RiskBand: string
{
    case Low = 'low';
    case Medium = 'medium';
    case High = 'high';
}
