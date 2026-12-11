<?php

declare(strict_types=1);

namespace App\Modules\Billing\Contracts;

/** What a product is (11 §10): a boost on one ad, or a period of a business plan. */
enum ProductKind: string
{
    case Boost = 'boost';
    case Plan = 'plan';
}
