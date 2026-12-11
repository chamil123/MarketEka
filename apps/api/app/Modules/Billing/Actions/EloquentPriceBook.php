<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Contracts\PriceBook;
use App\Modules\Billing\Contracts\PriceData;
use App\Modules\Billing\Contracts\ProductData;
use App\Modules\Billing\Contracts\ProductKind;
use App\Modules\Billing\Models\Price;
use App\Modules\Billing\Models\Product;
use App\Modules\Catalogue\Contracts\Categories;
use App\Modules\Catalogue\Contracts\Markets;
use App\Modules\Catalogue\Contracts\PostingRules;
use App\Shared\Audit\Actor;
use App\Shared\Audit\AuditLog;
use App\Shared\I18n\Text;
use App\Shared\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * What things cost (K-6-01; BR9). See PriceBook.
 *
 * The notice rule: a price that is new, or higher than the one it follows, starts no earlier than
 * the first whole day `catalogue.price_notice_days` from now (market time), so the price page shows
 * it at least that long before anyone pays it. A lower price may start today, at once.
 */
final readonly class EloquentPriceBook implements PriceBook
{
    /** The highest price staff may set, in rupees: a typing error, not a real price. */
    private const int MAX_RUPEES = 10_000_000;

    public function __construct(
        private Markets $markets,
        private Categories $categories,
        private AuditLog $audit,
    ) {}

    public function products(?ProductKind $kind = null): array
    {
        $query = Product::query()->where('market_id', $this->markets->default()->id)->orderBy('position')->orderBy('id');
        if ($kind !== null) {
            $query->where('kind', $kind->value);
        }
        $products = $query->get();
        $prices = Price::query()->whereIn('product_id', $products->modelKeys())->orderBy('effective_from')->get()->groupBy('product_id');
        $now = CarbonImmutable::now();

        return $products->map(fn (Product $product): ProductData => $this->data($product, $prices->get($product->id)?->all() ?? [], $now))->values()->all();
    }

    public function product(string $code): ?ProductData
    {
        $product = $this->find($code);
        if ($product === null) {
            return null;
        }

        return $this->data($product, Price::query()->where('product_id', $product->id)->orderBy('effective_from')->get()->all(), CarbonImmutable::now());
    }

    public function priceFor(string $code, ?int $categoryId, ?CarbonImmutable $at = null): ?PriceData
    {
        $product = $this->find($code);
        if ($product === null) {
            return null;
        }
        $at ??= CarbonImmutable::now();
        $top = $categoryId === null ? null : $this->categories->postingById($categoryId)?->topCategoryId;
        $price = ($top === null ? null : $this->inForce($product->id, $top, $at)) ?? $this->inForce($product->id, null, $at);

        return $price === null ? null : self::price($price, CarbonImmutable::now());
    }

    public function earliestStart(): CarbonImmutable
    {
        $zone = $this->markets->default()->timezone;
        $first = CarbonImmutable::now()->addDays((int) config('catalogue.price_notice_days', 30))->setTimezone($zone);

        return $first->equalTo($first->startOfDay()) ? $first : $first->startOfDay()->addDay();
    }

    public function schedule(string $code, ?int $topCategoryId, int $rupees, CarbonImmutable $startsOn, int $staffId, string $reason): PriceData
    {
        $reason = Text::normalize($reason);
        if (Text::length($reason) < 10) {
            throw ValidationException::withMessages(['reason' => trans('billing::errors.reason_required')]);
        }
        $product = $this->find($code);
        if ($product === null || $product->status !== Product::ACTIVE) {
            throw ValidationException::withMessages(['product' => trans('billing::errors.product_unknown')]);
        }
        if ($rupees < 1 || $rupees > self::MAX_RUPEES) {
            throw ValidationException::withMessages(['amount' => trans('billing::errors.amount_range', ['max' => number_format(self::MAX_RUPEES)])]);
        }
        $topIds = array_map(static fn (PostingRules $c): int => $c->categoryId, $this->categories->tops());
        if ($topCategoryId !== null && ! in_array($topCategoryId, $topIds, true)) {
            throw ValidationException::withMessages(['category_id' => trans('billing::errors.category_not_top')]);
        }

        $market = $this->markets->default();
        $now = CarbonImmutable::now();
        $day = $startsOn->setTimezone($market->timezone)->startOfDay();
        $today = $now->setTimezone($market->timezone)->startOfDay();
        if ($day->lessThan($today)) {
            throw ValidationException::withMessages(['starts_on' => trans('billing::errors.starts_in_past')]);
        }
        $from = $day->equalTo($today) ? $now : $day->utc();
        $amount = Money::ofMajor($rupees, $market->currency)->amountMinor;

        $price = DB::transaction(function () use ($product, $topCategoryId, $amount, $from, $market, $staffId, $reason): Price {
            Product::query()->whereKey($product->id)->lockForUpdate()->first();

            $follows = ($topCategoryId === null ? null : $this->inForce($product->id, $topCategoryId, $from)) ?? $this->inForce($product->id, null, $from);
            if ($follows !== null && $follows->amount_minor === $amount) {
                throw ValidationException::withMessages(['amount' => trans('billing::errors.same_price')]);
            }
            $earliest = $this->earliestStart();
            if (($follows === null || $amount > $follows->amount_minor) && $from->lessThan($earliest)) {
                throw ValidationException::withMessages(['starts_on' => trans('billing::errors.price_notice', [
                    'days' => (int) config('catalogue.price_notice_days', 30),
                    'date' => $earliest->format('Y-m-d'),
                ])]);
            }
            $clash = Price::query()->where('product_id', $product->id)->where('effective_from', $from)
                ->when($topCategoryId === null, static fn ($q) => $q->whereNull('category_id'), static fn ($q) => $q->where('category_id', $topCategoryId))
                ->exists();
            if ($clash) {
                throw ValidationException::withMessages(['starts_on' => trans('billing::errors.price_exists')]);
            }

            $price = Price::query()->create([
                'product_id' => $product->id,
                'category_id' => $topCategoryId,
                'amount_minor' => $amount,
                'currency' => (string) $market->currency->code,
                'effective_from' => $from,
                'created_by' => $staffId,
            ]);
            $this->audit->record('billing.price.scheduled', 'price', $price->id, before: $follows === null ? null : [
                'amount_minor' => $follows->amount_minor,
            ], after: [
                'product' => $product->code,
                'category_id' => $topCategoryId,
                'amount_minor' => $amount,
                'from' => $from->toIso8601String(),
            ], reason: $reason, actor: Actor::staff($staffId));

            return $price;
        });

        return self::price($price, CarbonImmutable::now());
    }

    public function cancel(int $priceId, int $staffId, string $reason): bool
    {
        $reason = Text::normalize($reason);
        if (Text::length($reason) < 10) {
            throw ValidationException::withMessages(['reason' => trans('billing::errors.reason_required')]);
        }

        return DB::transaction(function () use ($priceId, $staffId, $reason): bool {
            $price = Price::query()->lockForUpdate()->find($priceId);
            if ($price === null || ! $price->effective_from->isFuture()) {
                return false;
            }
            $code = Product::query()->whereKey($price->product_id)->value('code');
            $price->delete();
            $this->audit->record('billing.price.cancelled', 'price', $priceId, before: [
                'product' => $code,
                'category_id' => $price->category_id,
                'amount_minor' => $price->amount_minor,
                'from' => $price->effective_from->toIso8601String(),
            ], reason: $reason, actor: Actor::staff($staffId));

            return true;
        });
    }

    private function find(string $code): ?Product
    {
        return Product::query()->where('market_id', $this->markets->default()->id)->where('code', $code)->first();
    }

    /** The row in force at a moment for one group exactly (null: the price for every ad). */
    private function inForce(int $productId, ?int $categoryId, CarbonImmutable $at): ?Price
    {
        return Price::query()->where('product_id', $productId)
            ->when($categoryId === null, static fn ($q) => $q->whereNull('category_id'), static fn ($q) => $q->where('category_id', $categoryId))
            ->where('effective_from', '<=', $at)
            ->orderByDesc('effective_from')->orderByDesc('id')
            ->first();
    }

    /**
     * @param  list<Price>  $prices  the product's prices, oldest first
     */
    private function data(Product $product, array $prices, CarbonImmutable $now): ProductData
    {
        // Per group: the price in force (the last started) and those to come. Older ones are history.
        $kept = [];
        $current = [];
        foreach ($prices as $price) {
            $group = $price->category_id ?? 0;
            if ($price->effective_from->lessThanOrEqualTo($now)) {
                $current[$group] = $price;
            } else {
                $kept[] = $price;
            }
        }
        $rows = [...array_values($current), ...$kept];
        usort($rows, static fn (Price $a, Price $b): int => [$a->category_id ?? 0, $a->effective_from->getTimestamp()] <=> [$b->category_id ?? 0, $b->effective_from->getTimestamp()]);

        return new ProductData(
            id: $product->id,
            code: $product->code,
            kind: $product->kind,
            placement: $product->placement,
            planCode: $product->plan_id === null ? null : $product->plan?->code,
            days: $product->duration_days,
            active: $product->status === Product::ACTIVE,
            name: trans("billing::products.{$product->code}.name"),
            description: trans("billing::products.{$product->code}.description"),
            prices: array_map(static fn (Price $p): PriceData => self::price($p, $now), $rows),
        );
    }

    private static function price(Price $price, CarbonImmutable $now): PriceData
    {
        return new PriceData(
            id: $price->id,
            productId: $price->product_id,
            categoryId: $price->category_id,
            amountMinor: $price->amount_minor,
            currency: $price->currency,
            effectiveFrom: $price->effective_from,
            current: $price->effective_from->lessThanOrEqualTo($now),
        );
    }
}
