<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Models\Plan;
use App\Modules\Billing\Models\Product;
use App\Modules\Catalogue\Contracts\Markets;
use Illuminate\Support\Facades\DB;

/**
 * Writes config/billing.php's products and plans to the default market (K-6-01). Idempotent. A
 * plan's limits are written only when the plan is created: after that staff own them. A product
 * that left the list is retired, never deleted: orders point at it.
 */
final readonly class SyncProducts
{
    public function __construct(private Markets $markets) {}

    /** @return array{products: int, plans: int} how many rows were created */
    public function run(): array
    {
        $market = $this->markets->default();
        $created = ['products' => 0, 'plans' => 0];

        DB::transaction(function () use ($market, &$created): void {
            $position = 0;
            $plans = [];
            /** @var array<string, array<string, int|bool>> $features */
            $features = (array) config('billing.plans', []);
            foreach ($features as $code => $limits) {
                $plan = Plan::query()->firstOrCreate(
                    ['market_id' => $market->id, 'code' => $code],
                    ['features' => $limits, 'status' => 'active', 'position' => $position],
                );
                $created['plans'] += $plan->wasRecentlyCreated ? 1 : 0;
                $plan->update(['position' => $position++, 'status' => 'active']);
                $plans[$code] = $plan->id;
            }
            Plan::query()->where('market_id', $market->id)->whereNotIn('code', array_keys($features))->update(['status' => 'retired']);

            $position = 0;
            /** @var array<string, array{kind: string, placement?: string, plan?: string, days: int|null}> $products */
            $products = (array) config('billing.products', []);
            foreach ($products as $code => $definition) {
                $values = [
                    'kind' => $definition['kind'],
                    'placement' => $definition['placement'] ?? null,
                    'plan_id' => isset($definition['plan']) ? ($plans[$definition['plan']] ?? null) : null,
                    'duration_days' => $definition['days'],
                    'status' => Product::ACTIVE,
                    'position' => $position++,
                ];
                $product = Product::query()->updateOrCreate(['market_id' => $market->id, 'code' => $code], $values);
                $created['products'] += $product->wasRecentlyCreated ? 1 : 0;
            }
            Product::query()->where('market_id', $market->id)->whereNotIn('code', array_keys($products))->update(['status' => Product::RETIRED]);
        });

        return $created;
    }
}
