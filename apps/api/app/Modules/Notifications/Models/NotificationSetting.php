<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * A member's settings for being told (K-4-14): quiet hours.
 *
 * @property int $user_id
 * @property bool $quiet_hours
 * @property CarbonImmutable|null $updated_at
 */
final class NotificationSetting extends Model
{
    public const null CREATED_AT = null;

    public $incrementing = false;

    protected $primaryKey = 'user_id';

    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'quiet_hours' => 'boolean',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
