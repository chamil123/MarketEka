<?php

declare(strict_types=1);

namespace App\Modules\Identity\Models;

use App\Modules\Identity\Contracts\DeviceKind;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * A member's signed-in device (K-1-14, 11 §3 sessions): a website session or an app token. The
 * session itself lives in the session store; this row is what the member sees in their device
 * list, and what lets them sign a device out. Kept 90 days after the last activity.
 *
 * @property int $id
 * @property string $public_id
 * @property int $user_id
 * @property DeviceKind $kind
 * @property int|null $token_id
 * @property string|null $device_hash
 * @property string $device_label
 * @property string|null $ip
 * @property string|null $user_agent
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $last_active_at
 * @property CarbonImmutable|null $reverified_at
 * @property CarbonImmutable|null $revoked_at
 */
final class MemberSession extends Model
{
    public const null UPDATED_AT = null;

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        self::creating(static function (self $session): void {
            $session->public_id ??= (string) Str::ulid();
        });
    }

    /**
     * Devices still signed in: not signed out, and, for website sessions, used within the
     * session lifetime.
     *
     * @param  Builder<self>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $idle = now()->subMinutes((int) config('session.lifetime'));

        $query->whereNull('revoked_at')
            ->where(fn (Builder $q) => $q->where('kind', DeviceKind::App->value)->orWhere('last_active_at', '>=', $idle));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'kind' => DeviceKind::class,
            'token_id' => 'integer',
            'created_at' => 'immutable_datetime',
            'last_active_at' => 'immutable_datetime',
            'reverified_at' => 'immutable_datetime',
            'revoked_at' => 'immutable_datetime',
        ];
    }
}
