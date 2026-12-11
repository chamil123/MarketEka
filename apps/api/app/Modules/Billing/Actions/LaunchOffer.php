<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Contracts\BusinessPlans;
use App\Modules\Billing\Contracts\OrderOffer;
use App\Modules\Billing\Models\Order;
use App\Modules\Billing\Models\Product;
use App\Modules\Catalogue\Contracts\Markets;
use App\Shared\Features\Features;
use Illuminate\Support\Facades\DB;

/**
 * The launch offer (D11, K-6-09): the first `billing.launch_offer.businesses` verified businesses
 * get the plan `billing.launch_offer.product` free from the day they are verified, once each. A
 * business verified again after a withdrawal does not get it twice. While the `launch_offer`
 * flag is off, or once the offer is used up, it gives nothing.
 */
final readonly class LaunchOffer
{
    public function __construct(
        private PlaceOrder $place,
        private BusinessPlans $plans,
        private Markets $markets,
        private Features $features,
    ) {}

    public function give(int $memberId, int $businessId): ?Order
    {
        if (! $this->features->enabled('launch_offer')) {
            return null;
        }
        $code = (string) config('billing.launch_offer.product', 'plan_pro_12m');
        $key = 'launch:'.$businessId;

        return DB::transaction(function () use ($memberId, $businessId, $code, $key): ?Order {
            // One at a time, so that two verified at once cannot both be the 300th.
            $product = Product::query()->where('market_id', $this->markets->default()->id)->where('code', $code)->lockForUpdate()->first();
            if ($product === null) {
                return null;
            }
            $given = Order::query()->where('idempotency_key', $key)->first();
            if ($given !== null) {
                return null;
            }
            if ($this->plans->launchOffersGiven() >= (int) config('billing.launch_offer.businesses', 300)) {
                return null;
            }

            return $this->place->plan($memberId, $businessId, $code, $key, OrderOffer::LaunchOffer);
        });
    }
}
