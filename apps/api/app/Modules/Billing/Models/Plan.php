<?php

declare(strict_types=1);

namespace App\Modules\Billing\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * A business plan and its limits (K-6-01, 13 §4.2).
 *
 * @property int $id
 * @property int $market_id
 * @property string $code free, plus, pro
 * @property array<string, int|bool> $features limits and tools: live_ads, team_members, bumps_per_month...
 * @property string $status active, retired
 * @property int $position
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class Plan extends Model
{
    protected $guarded = ['id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'market_id' => 'integer',
            'features' => 'array',
            'position' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
