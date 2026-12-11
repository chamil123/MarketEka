<?php

declare(strict_types=1);

namespace App\Shared\Analytics;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * One product analytics event (K-4-25). Written by `Analytics` only, as config/analytics.php
 * allows it.
 *
 * @property int $id
 * @property string $name
 * @property CarbonImmutable $occurred_at
 * @property CarbonImmutable $received_at
 * @property string $platform web or app
 * @property string|null $anon_id a random id of one browser tab
 * @property int|null $user_id
 * @property string|null $value
 * @property array<string, bool|int|float|string> $props
 */
final class ActivityEvent extends Model
{
    public $timestamps = false;

    protected $table = 'activity_events';

    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'occurred_at' => 'immutable_datetime',
            'received_at' => 'immutable_datetime',
            'user_id' => 'integer',
            'props' => 'array',
        ];
    }
}
