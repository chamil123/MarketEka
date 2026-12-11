<?php

declare(strict_types=1);

namespace App\Modules\Billing\Contracts;

/**
 * Why an order cost less than its price, when it did (K-6-01, K-6-10).
 *
 *   staff_grant   staff gave it, with a reason (audited)
 *   launch_offer  a business plan free for the first verified businesses (D11)
 *   promo_code    a promo code took some or all of the price off (`orders.promo_code_id`)
 *   credit        paid with one of the member's free credits (a credit_transactions row)
 */
enum OrderOffer: string
{
    case StaffGrant = 'staff_grant';
    case LaunchOffer = 'launch_offer';
    case PromoCode = 'promo_code';
    case Credit = 'credit';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $o): string => $o->value, self::cases());
    }
}
