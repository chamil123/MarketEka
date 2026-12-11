<?php

declare(strict_types=1);

namespace App\Modules\Search\Actions;

use App\Modules\Listings\Contracts\AdCard;
use Carbon\CarbonImmutable;

/**
 * An ad in a recently viewed list (K-4-15): its card, and when the member last opened it; null
 * for a guest's list, whose times stay on their device.
 */
final readonly class ViewedAd
{
    public function __construct(
        public AdCard $card,
        public ?CarbonImmutable $viewedAt = null,
    ) {}
}
