<?php

declare(strict_types=1);

namespace App\Modules\Trust\Contracts;

/**
 * The risk rules at posting (K-2-17, config/risk.php). Each one that fires holds an ad for a
 * person to read; none rejects an ad.
 */
enum RiskRule: string
{
    case ScreeningTerm = 'screening_term';
    case ContactInText = 'contact_in_text';
    case LinkInText = 'link_in_text';
    case PriceOutsideRange = 'price_outside_range';
    case Burst = 'burst';
    case EarlierRemoval = 'earlier_removal';
    case NewSeller = 'new_seller';
    /** A photo of the ad is also on an ad of another account (K-7-07). */
    case PhotoReused = 'photo_reused';
}
