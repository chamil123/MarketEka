<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * A member's choice for a kind of notice on a channel (K-4-14). Keyed by all three columns.
 *
 * @property int $user_id
 * @property string $type a NoticeKind
 * @property string $channel email or push
 * @property bool $enabled
 * @property CarbonImmutable|null $updated_at
 */
final class NotificationPreference extends Model
{
    public const null CREATED_AT = null;

    public $incrementing = false;

    protected $primaryKey = null;

    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'enabled' => 'boolean',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
