<?php

declare(strict_types=1);

namespace App\Modules\Billing\Models;

use App\Modules\Billing\Contracts\ProductKind;
use App\Modules\Listings\Contracts\AdPlacement;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Something Marketeka sells (K-6-01): a boost, or a period of a plan. Defined in config/billing.php.
 *
 * @property int $id
 * @property int $market_id
 * @property string $code
 * @property ProductKind $kind
 * @property AdPlacement|null $placement
 * @property int|null $plan_id
 * @property int|null $duration_days
 * @property string $status active, retired
 * @property int $position
 * @property-read Plan|null $plan
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class Product extends Model
{
    public const string ACTIVE = 'active';

    public const string RETIRED = 'retired';

    protected $guarded = ['id'];

    /** @return BelongsTo<Plan, $this> */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    /** @return HasMany<Price, $this> */
    public function prices(): HasMany
    {
        return $this->hasMany(Price::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'market_id' => 'integer',
            'kind' => ProductKind::class,
            'placement' => AdPlacement::class,
            'plan_id' => 'integer',
            'duration_days' => 'integer',
            'position' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
