<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * A device's push subscription: a browser's web push subscription (K-4-13; `kind` web), whose keys
 * are stored encrypted, or an app's Firebase token (K-4-24; `kind` app, in `endpoint`, with its
 * `platform`).
 *
 * @property int $id
 * @property string $public_id
 * @property int $user_id
 * @property string $device_id
 * @property string $endpoint
 * @property string $endpoint_hash
 * @property string $kind web or app
 * @property string|null $platform android or ios, for an app
 * @property string|null $p256dh
 * @property string|null $auth
 * @property string $device_label
 * @property CarbonImmutable|null $last_ok_at
 * @property int $failed_count
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
final class PushSubscription extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['endpoint', 'p256dh', 'auth'];

    public static function hashOf(string $endpoint): string
    {
        return hash('sha256', $endpoint);
    }

    protected static function booted(): void
    {
        self::creating(static function (self $subscription): void {
            $subscription->public_id ??= (string) Str::ulid();
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'p256dh' => 'encrypted',
            'auth' => 'encrypted',
            'last_ok_at' => 'immutable_datetime',
            'failed_count' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
