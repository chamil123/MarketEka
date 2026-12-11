<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Contracts\OrderStatus;
use App\Modules\Billing\Contracts\PromoCodeData;
use App\Modules\Billing\Contracts\PromoCodes;
use App\Modules\Billing\Contracts\PromoQuote;
use App\Modules\Billing\Contracts\PromoTerms;
use App\Modules\Billing\Models\Order;
use App\Modules\Billing\Models\Product;
use App\Modules\Billing\Models\PromoCode;
use App\Modules\Catalogue\Contracts\Markets;
use App\Shared\Audit\Actor;
use App\Shared\Audit\AuditLog;
use App\Shared\Http\ApiException;
use App\Shared\I18n\Text;
use App\Shared\Table\TableQuery;
use App\Shared\Table\TableResult;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Promo codes (K-6-10). See PromoCodes. */
final readonly class EloquentPromoCodes implements PromoCodes
{
    /** Letters and digits, a dash inside, 3 to 24 long: easy to read out and to type on a phone [A]. */
    private const string FORMAT = '/^[A-Z0-9](?:[A-Z0-9-]{1,22})[A-Z0-9]$/';

    public function __construct(
        private Markets $markets,
        private AuditLog $audit,
    ) {}

    public function list(TableQuery $query): TableResult
    {
        $rows = PromoCode::query()->where('market_id', $this->markets->default()->id);
        $now = CarbonImmutable::now();
        match ($query->filter('state')) {
            'stopped' => $rows->whereNotNull('stopped_at'),
            'upcoming' => $rows->whereNull('stopped_at')->where('starts_at', '>', $now),
            'ended' => $rows->whereNull('stopped_at')->where('ends_at', '<=', $now),
            'open' => $rows->whereNull('stopped_at')->where('starts_at', '<=', $now)
                ->where(static fn (Builder $q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', $now)),
            default => null,
        };
        $query->applySearch($rows, ['code', 'note']);
        $query->applySort($rows, ['created_at' => 'created_at', 'code' => 'code']);
        $currency = (string) $this->markets->default()->currency->code;

        return $query->paginate($rows, fn (PromoCode $code): PromoCodeData => $this->data($code, $currency));
    }

    public function create(PromoTerms $terms, int $staffId, string $reason): PromoCodeData
    {
        $reason = Text::normalize($reason);
        $code = self::normalize($terms->code);
        $note = Text::normalize($terms->note);
        $market = $this->markets->default();
        $errors = [];
        if (preg_match(self::FORMAT, $code) !== 1) {
            $errors['code'] = trans('billing::errors.promo_format');
        } elseif (PromoCode::query()->where('market_id', $market->id)->where('code', $code)->exists()) {
            $errors['code'] = trans('billing::errors.promo_taken');
        }
        if (($terms->percentOff === null) === ($terms->amountOffRupees === null)
            || ($terms->percentOff !== null && ($terms->percentOff < 1 || $terms->percentOff > 100))
            || ($terms->amountOffRupees !== null && ($terms->amountOffRupees < 1 || $terms->amountOffRupees > 1_000_000))) {
            $errors['discount'] = trans('billing::errors.promo_discount');
        }
        $known = Product::query()->where('market_id', $market->id)->where('status', Product::ACTIVE)->pluck('code')->all();
        if ($terms->products !== null && ($terms->products === [] || array_diff($terms->products, $known) !== [])) {
            $errors['products'] = trans('billing::errors.product_unknown');
        }
        if ($terms->startsAt->lessThan(CarbonImmutable::now($market->timezone)->startOfDay())) {
            $errors['starts_on'] = trans('billing::errors.starts_in_past');
        }
        if ($terms->endsAt !== null && ! $terms->endsAt->greaterThan($terms->startsAt)) {
            $errors['ends_on'] = trans('billing::errors.promo_ends');
        }
        if ($terms->maxUses !== null && $terms->maxUses < 1) {
            $errors['max_uses'] = trans('billing::errors.promo_uses');
        }
        if ($terms->perMember < 1 || $terms->perMember > 100) {
            $errors['per_member'] = trans('billing::errors.promo_uses');
        }
        if (Text::length($note) < 3 || Text::length($note) > 200) {
            $errors['note'] = trans('billing::errors.promo_note');
        }
        if (Text::length($reason) < 10) {
            $errors['reason'] = trans('billing::errors.reason_required');
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $promo = DB::transaction(function () use ($market, $terms, $code, $note, $staffId, $reason): PromoCode {
            $promo = PromoCode::query()->create([
                'market_id' => $market->id,
                'code' => $code,
                'percent_off' => $terms->percentOff,
                'amount_off_minor' => $terms->amountOffRupees === null ? null : $terms->amountOffRupees * 100,
                'products' => $terms->products === null ? null : array_values(array_unique($terms->products)),
                'starts_at' => $terms->startsAt,
                'ends_at' => $terms->endsAt,
                'max_uses' => $terms->maxUses,
                'per_member' => $terms->perMember,
                'note' => $note,
                'created_by' => $staffId,
            ]);
            $this->audit->record('billing.promo.created', 'promo_code', $promo->id, after: [
                'code' => $promo->code,
                'percent_off' => $promo->percent_off,
                'amount_off_minor' => $promo->amount_off_minor,
                'products' => $promo->products,
                'starts_at' => $promo->starts_at->toIso8601String(),
                'ends_at' => $promo->ends_at?->toIso8601String(),
                'max_uses' => $promo->max_uses,
                'per_member' => $promo->per_member,
            ], reason: $reason, actor: Actor::staff($staffId));

            return $promo;
        });

        return $this->data($promo, (string) $market->currency->code);
    }

    public function stop(int $id, int $staffId, string $reason): bool
    {
        $reason = Text::normalize($reason);
        if (Text::length($reason) < 10) {
            throw ValidationException::withMessages(['reason' => trans('billing::errors.reason_required')]);
        }

        return DB::transaction(function () use ($id, $staffId, $reason): bool {
            $promo = PromoCode::query()->where('market_id', $this->markets->default()->id)->lockForUpdate()->find($id);
            if ($promo === null || $promo->stopped_at !== null) {
                return false;
            }
            $promo->update(['stopped_at' => CarbonImmutable::now(), 'stopped_by' => $staffId]);
            $this->audit->record('billing.promo.stopped', 'promo_code', $promo->id, before: ['code' => $promo->code], reason: $reason, actor: Actor::staff($staffId));

            return true;
        });
    }

    public function check(int $memberId, string $code, string $productCode, int $subtotalMinor): PromoQuote
    {
        $promo = $this->usable($memberId, $code, $productCode, lock: false);
        $discount = $promo->discountOn($subtotalMinor);

        return new PromoQuote($promo->code, $subtotalMinor, $discount, $subtotalMinor - $discount);
    }

    /**
     * The code, when this member may use it on this product now. Inside the order's transaction,
     * it is locked, so two members cannot take the last use at once.
     */
    public function usable(int $memberId, string $code, string $productCode, bool $lock = true): PromoCode
    {
        $rows = PromoCode::query()->where('market_id', $this->markets->default()->id)->where('code', self::normalize($code));
        $promo = ($lock ? $rows->lockForUpdate() : $rows)->first();
        if ($promo === null) {
            throw new ApiException('promo_unknown', 'billing::errors.promo_unknown', 409);
        }
        if (! $promo->open(CarbonImmutable::now())) {
            throw new ApiException('promo_closed', 'billing::errors.promo_closed', 409);
        }
        if (! $promo->covers($productCode)) {
            throw new ApiException('promo_not_for_product', 'billing::errors.promo_not_for_product', 409);
        }
        if ($promo->max_uses !== null && self::uses($promo->id)->count() >= $promo->max_uses) {
            throw new ApiException('promo_used_up', 'billing::errors.promo_used_up', 409);
        }
        if (self::uses($promo->id)->where('user_id', $memberId)->count() >= $promo->per_member) {
            throw new ApiException('promo_already_used', 'billing::errors.promo_already_used', 409);
        }

        return $promo;
    }

    /** Upper case, without spaces: "avurudu 25" is AVURUDU25. */
    public static function normalize(string $code): string
    {
        return strtoupper((string) preg_replace('/\s+/u', '', $code));
    }

    /**
     * Orders that used the code: paid, or waiting to be (an abandoned one gives it back when it expires).
     *
     * @return Builder<Order>
     */
    private static function uses(int $promoId): Builder
    {
        return Order::query()->where('promo_code_id', $promoId)->whereIn('status', [OrderStatus::Pending->value, OrderStatus::Paid->value]);
    }

    private function data(PromoCode $promo, string $currency): PromoCodeData
    {
        $now = CarbonImmutable::now();

        return new PromoCodeData(
            id: $promo->id,
            code: $promo->code,
            percentOff: $promo->percent_off,
            amountOffMinor: $promo->amount_off_minor,
            currency: $currency,
            products: $promo->products,
            startsAt: $promo->starts_at,
            endsAt: $promo->ends_at,
            maxUses: $promo->max_uses,
            perMember: $promo->per_member,
            uses: self::uses($promo->id)->count(),
            note: $promo->note,
            createdBy: $promo->created_by,
            stoppedAt: $promo->stopped_at,
            state: match (true) {
                $promo->stopped_at !== null => 'stopped',
                $promo->starts_at->greaterThan($now) => 'upcoming',
                $promo->ends_at !== null && ! $promo->ends_at->greaterThan($now) => 'ended',
                default => 'open',
            },
        );
    }
}
