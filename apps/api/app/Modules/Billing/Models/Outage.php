<?php

declare(strict_types=1);

namespace App\Modules\Billing\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * A time the site or its search did not work, as staff recorded it (K-6-08). The boosts running
 * then get the time back; the bumps done then are done again. Never changed after it is recorded.
 *
 * @property int $id
 * @property string $public_id
 * @property string $what site or search
 * @property CarbonImmutable $starts_at
 * @property CarbonImmutable $ends_at
 * @property string $reason
 * @property int $recorded_by
 * @property int $boosts_extended
 * @property int $bumps_repeated
 * @property CarbonImmutable|null $created_at
 */
final class Outage extends Model
{
    public const array WHAT = ['site', 'search'];

    public $timestamps = false;

    protected $table = 'billing_outages';

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        self::creating(static function (self $outage): void {
            $outage->public_id ??= (string) Str::ulid();
            $outage->created_at ??= CarbonImmutable::now();
        });
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'starts_at' => 'immutable_datetime', 'ends_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime',
            'recorded_by' => 'integer', 'boosts_extended' => 'integer', 'bumps_repeated' => 'integer',
        ];
    }
}
