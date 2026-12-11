<?php

declare(strict_types=1);

namespace App\Modules\Billing\Actions;

use App\Modules\Billing\Contracts\CreditData;
use App\Modules\Billing\Contracts\Credits;
use App\Modules\Billing\Contracts\PriceBook;
use App\Modules\Billing\Contracts\ProductKind;
use App\Modules\Billing\Events\CreditsGiven;
use App\Modules\Billing\Models\CreditGrant;
use App\Modules\Billing\Models\CreditTransaction;
use App\Modules\Billing\Models\Product;
use App\Modules\Catalogue\Contracts\Markets;
use App\Modules\Identity\Contracts\Members;
use App\Shared\Audit\Actor;
use App\Shared\Audit\AuditLog;
use App\Shared\Http\ApiException;
use App\Shared\I18n\Text;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Free credits (K-6-10). See Credits. */
final readonly class EloquentCredits implements Credits
{
    public function __construct(
        private Markets $markets,
        private PriceBook $prices,
        private Members $members,
        private AuditLog $audit,
    ) {}

    public function available(int $memberId): array
    {
        return self::usable($memberId)->with('product')->orderBy('expires_at')->orderBy('id')->get()
            ->map(fn (CreditGrant $grant): CreditData => $this->data($grant))->values()->all();
    }

    public function grants(int $memberId): array
    {
        return CreditGrant::query()->with('product')->where('user_id', $memberId)->orderByDesc('id')->get()
            ->map(fn (CreditGrant $grant): CreditData => $this->data($grant))->values()->all();
    }

    public function left(int $memberId, string $productCode): int
    {
        return (int) self::usable($memberId)
            ->whereHas('product', static fn (Builder $q) => $q->where('code', $productCode))
            ->get()->sum(static fn (CreditGrant $grant): int => $grant->left());
    }

    public function give(int $memberId, string $productCode, int $units, int $days, int $staffId, string $reason): CreditData
    {
        $reason = Text::normalize($reason);
        $errors = [];
        if ($this->members->find($memberId) === null) {
            $errors['member'] = trans('billing::errors.member_unknown');
        }
        $product = $this->boost($productCode);
        if ($product === null) {
            $errors['product'] = trans('billing::errors.product_unknown');
        }
        $limits = (array) config('billing.credits');
        if ($units < 1 || $units > (int) ($limits['max_units'] ?? 10)) {
            $errors['units'] = trans('billing::errors.credit_units', ['max' => (int) ($limits['max_units'] ?? 10)]);
        }
        if ($days < 1 || $days > (int) ($limits['max_days'] ?? 365)) {
            $errors['days'] = trans('billing::errors.credit_days', ['max' => (int) ($limits['max_days'] ?? 365)]);
        }
        if (Text::length($reason) < 10) {
            $errors['reason'] = trans('billing::errors.reason_required');
        }
        if ($errors !== [] || $product === null) {
            throw ValidationException::withMessages($errors);
        }

        $grant = DB::transaction(function () use ($memberId, $product, $units, $days, $staffId, $reason): CreditGrant {
            $grant = $this->grant($memberId, $product, $units, $days, CreditGrant::STAFF, null, $staffId, $reason);
            $this->audit->record('billing.credit.granted', 'credit_grant', $grant->id, after: [
                'member' => $memberId,
                'product' => $product->code,
                'units' => $units,
                'expires_at' => $grant->expires_at->toIso8601String(),
            ], reason: $reason, actor: Actor::staff($staffId));

            return $grant;
        });
        event(new CreditsGiven($memberId, $units, $grant->expires_at, CreditGrant::STAFF));

        return $this->data($grant->load('product'));
    }

    /** Writes a grant and its transaction. The caller holds the transaction. */
    public function grant(int $memberId, Product $product, int $units, int $days, string $source, ?string $key, ?int $staffId, ?string $reason): CreditGrant
    {
        $grant = CreditGrant::query()->create([
            'user_id' => $memberId,
            'product_id' => $product->id,
            'units' => $units,
            'used' => 0,
            'source' => $source,
            'key' => $key,
            'granted_by' => $staffId,
            'reason' => $reason,
            // To the end of the last day, in the market's time zone.
            'expires_at' => CarbonImmutable::now($this->markets->default()->timezone)->addDays($days)->endOfDay()->utc(),
        ]);
        CreditTransaction::query()->create(['credit_grant_id' => $grant->id, 'kind' => CreditTransaction::GRANT, 'units' => $units]);

        return $grant;
    }

    /**
     * Spends one credit of this product on an order: the one that expires first. Inside the
     * order's transaction; throws an ApiException (409 no_credit) when the member has none.
     */
    public function spend(int $memberId, int $productId, int $orderId): void
    {
        $grant = self::usable($memberId)->where('product_id', $productId)->orderBy('expires_at')->orderBy('id')->lockForUpdate()->first();
        if ($grant === null) {
            throw new ApiException('no_credit', 'billing::errors.no_credit', 409);
        }
        $grant->update(['used' => $grant->used + 1]);
        CreditTransaction::query()->create(['credit_grant_id' => $grant->id, 'order_id' => $orderId, 'kind' => CreditTransaction::SPEND, 'units' => -1]);
    }

    /** Gives back the credit an order was paid with (the order refunded, K-6-11), once. */
    public function giveBack(int $orderId): bool
    {
        return DB::transaction(static function () use ($orderId): bool {
            $spent = CreditTransaction::query()->where('order_id', $orderId)->where('kind', CreditTransaction::SPEND)->first();
            if ($spent === null || CreditTransaction::query()->where('order_id', $orderId)->where('kind', CreditTransaction::RETURN)->exists()) {
                return false;
            }
            $grant = CreditGrant::query()->lockForUpdate()->findOrFail($spent->credit_grant_id);
            $grant->update(['used' => max(0, $grant->used - 1)]);
            CreditTransaction::query()->create(['credit_grant_id' => $grant->id, 'order_id' => $orderId, 'kind' => CreditTransaction::RETURN, 'units' => 1]);

            return true;
        });
    }

    /** An active boost of the default market, or null. */
    public function boost(string $productCode): ?Product
    {
        $product = Product::query()->where('market_id', $this->markets->default()->id)->where('code', $productCode)->first();

        return $product !== null && $product->status === Product::ACTIVE && $product->kind === ProductKind::Boost ? $product : null;
    }

    /** @return Builder<CreditGrant> */
    private static function usable(int $memberId): Builder
    {
        return CreditGrant::query()->where('user_id', $memberId)->where('expires_at', '>', CarbonImmutable::now())->whereColumn('used', '<', 'units');
    }

    private function data(CreditGrant $grant): CreditData
    {
        return new CreditData(
            publicId: $grant->public_id,
            productCode: $grant->product->code,
            productName: $this->prices->product($grant->product->code)->name ?? $grant->product->code,
            units: $grant->units,
            used: $grant->used,
            left: $grant->expires_at->isFuture() ? $grant->left() : 0,
            source: $grant->source === CreditGrant::LAUNCH ? 'launch' : 'staff',
            expiresAt: $grant->expires_at,
            createdAt: $grant->created_at,
            grantedBy: $grant->granted_by,
            reason: $grant->reason,
        );
    }
}
