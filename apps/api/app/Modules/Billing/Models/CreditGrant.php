<?php

declare(strict_types=1);

namespace App\Modules\Billing\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * Free credits given to a member (K-6-10): `units` of one boost, usable until `expires_at`.
 * `used` counts those spent (less those given back), changed only under a lock, with a
 * CreditTransaction for each change.
 *
 * @property int $id
 * @property string $public_id
 * @property int $user_id
 * @property int $product_id
 * @property int $units
 * @property int $used
 * @property string $source launch or staff
 * @property string|null $key
 * @property int|null $granted_by staff
 * @property string|null $reason
 * @property CarbonImmutable $expires_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Product $product
 */
final class CreditGrant extends Model
{
    public const LAUNCH = 'launch';

    public const STAFF = 'staff';

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        self::creating(static function (self $grant): void {
            $grant->public_id ??= (string) Str::ulid();
        });
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function left(): int
    {
        return max(0, $this->units - $this->used);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'product_id' => 'integer',
            'units' => 'integer',
            'used' => 'integer',
            'granted_by' => 'integer',
            'expires_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
