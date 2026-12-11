<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Events\CreditsGiven;
use App\Modules\Billing\Models\CreditGrant;
use App\Modules\Billing\Models\Product;
use App\Shared\Features\Features;
use Illuminate\Support\Facades\DB;

/**
 * The launch credits (K-6-10, PAY-11): free boosts for the first `billing.launch_credits.members`
 * members whose ad goes live, once each, while the `launch_credits` flag is on, so sellers can see
 * what a boost does before paying for one [A].
 */
final readonly class LaunchCredits
{
    public function __construct(
        private Features $features,
        private EloquentCredits $credits,
    ) {}

    /** Gives them, once; false when the flag is off, the member had them, or they have all been given. */
    public function give(int $memberId): bool
    {
        if (! $this->features->enabled('launch_credits')) {
            return false;
        }
        $config = (array) config('billing.launch_credits');
        /** @var array<string, int> $boosts */
        $boosts = (array) ($config['credits'] ?? []);
        $products = [];
        foreach ($boosts as $code => $units) {
            $product = $this->credits->boost((string) $code);
            if ($product !== null && (int) $units > 0) {
                $products[] = [$product, (int) $units];
            }
        }
        if ($products === []) {
            return false;
        }
        $days = (int) ($config['days'] ?? 90);

        $given = DB::transaction(function () use ($memberId, $products, $config, $days): ?CreditGrant {
            // One at a time, so the count cannot run past the limit.
            Product::query()->whereKey(array_map(static fn (array $p): int => $p[0]->id, $products))->orderBy('id')->lockForUpdate()->get();
            if (CreditGrant::query()->where('user_id', $memberId)->where('source', CreditGrant::LAUNCH)->exists()) {
                return null;
            }
            if (CreditGrant::query()->where('source', CreditGrant::LAUNCH)->distinct()->count('user_id') >= (int) ($config['members'] ?? 0)) {
                return null;
            }
            $last = null;
            foreach ($products as [$product, $units]) {
                $last = $this->credits->grant($memberId, $product, $units, $days, CreditGrant::LAUNCH, "launch:{$memberId}:{$product->code}", null, null);
            }

            return $last;
        });
        if ($given === null) {
            return false;
        }
        event(new CreditsGiven($memberId, array_sum(array_map(static fn (array $p): int => $p[1], $products)), $given->expires_at, CreditGrant::LAUNCH));

        return true;
    }
}
