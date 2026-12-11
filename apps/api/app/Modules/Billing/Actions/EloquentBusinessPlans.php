<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Contracts\BusinessPlan;
use App\Modules\Billing\Contracts\BusinessPlans;
use App\Modules\Billing\Contracts\OrderOffer;
use App\Modules\Billing\Contracts\OrderStatus;
use App\Modules\Billing\Contracts\ProductKind;
use App\Modules\Billing\Models\Order;
use App\Modules\Billing\Models\OrderItem;
use App\Modules\Billing\Models\Plan;
use App\Modules\Business\Contracts\Businesses;
use App\Modules\Catalogue\Contracts\Markets;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/** Business plans from the paid plan items of each business's orders (K-6-09). */
final readonly class EloquentBusinessPlans implements BusinessPlans
{
    public function __construct(
        private Businesses $businesses,
        private Markets $markets,
    ) {}

    public function current(int $businessId): BusinessPlan
    {
        if ($this->businesses->find($businessId)?->verification !== 'verified') {
            return $this->free();
        }
        $now = CarbonImmutable::now();
        // Periods still to end, earliest first; both dates are set on a paid plan item.
        $periods = $this->periods($businessId)->filter(static fn (OrderItem $item): bool => $item->ends_at?->greaterThan($now) === true)->values();
        $current = $periods->first(static fn (OrderItem $item): bool => $item->starts_at?->lessThanOrEqualTo($now) === true);
        $plan = $current?->product->plan;
        if ($current === null || $current->ends_at === null || $plan === null) {
            return $this->free();
        }

        // The plan runs on through the periods of it that follow without a gap; the run, through any plan.
        $until = $current->ends_at;
        $runEnd = $current->ends_at;
        $same = true;
        foreach ($periods as $item) {
            if ($item->is($current) || $item->starts_at === null || $item->ends_at === null) {
                continue;
            }
            if ($item->starts_at->greaterThan($runEnd)) {
                break;
            }
            $same = $same && $item->product->plan_id === $plan->id;
            if ($same) {
                $until = $until->max($item->ends_at);
            }
            $runEnd = $runEnd->max($item->ends_at);
        }

        return new BusinessPlan(
            code: $plan->code,
            name: (string) trans("billing::plans.{$plan->code}"),
            features: $plan->features,
            until: $until,
            offer: $current->order->offer,
            runEnd: $runEnd,
        );
    }

    public function runEnd(int $businessId, ?int $exceptItemId = null): ?CarbonImmutable
    {
        $end = self::planItems()
            ->whereHas('order', static fn (Builder $query) => $query->where('business_id', $businessId)->where('status', OrderStatus::Paid->value))
            ->when($exceptItemId !== null, static fn (Builder $query) => $query->whereKeyNot($exceptItemId))
            ->where('ends_at', '>', CarbonImmutable::now())
            ->max('ends_at');

        return $end === null ? null : CarbonImmutable::parse((string) $end);
    }

    public function orders(int $businessId): array
    {
        return Order::query()->with('items.product')
            ->where('business_id', $businessId)
            ->whereHas('items.product', static fn (Builder $query) => $query->where('kind', ProductKind::Plan->value))
            ->orderByDesc('created_at')->orderByDesc('id')
            ->get()
            ->map(static fn (Order $order) => EloquentOrders::data($order))
            ->values()->all();
    }

    public function launchOffersGiven(): int
    {
        return Order::query()->where('offer', OrderOffer::LaunchOffer->value)->where('status', OrderStatus::Paid->value)->whereNotNull('business_id')->distinct()->count('business_id');
    }

    /** @return Collection<int, OrderItem> the business's paid plan periods, earliest first */
    private function periods(int $businessId): Collection
    {
        return self::planItems()->with(['product.plan', 'order'])
            ->whereHas('order', static fn (Builder $query) => $query->where('business_id', $businessId)->where('status', OrderStatus::Paid->value))
            ->whereNotNull('starts_at')->whereNotNull('ends_at')
            ->orderBy('starts_at')->orderBy('id')
            ->get();
    }

    /** @return Builder<OrderItem> */
    private static function planItems(): Builder
    {
        return OrderItem::query()->whereHas('product', static fn (Builder $query) => $query->where('kind', ProductKind::Plan->value));
    }

    private function free(): BusinessPlan
    {
        $plan = Plan::query()->where('market_id', $this->markets->default()->id)->where('code', 'free')->first();

        return new BusinessPlan(
            code: 'free',
            name: (string) trans('billing::plans.free'),
            features: $plan->features ?? (array) config('billing.plans.free', []),
            until: null,
            offer: null,
            runEnd: null,
        );
    }
}
