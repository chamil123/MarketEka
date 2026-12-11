<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Models;

use App\Modules\Notifications\Contracts\NoticeType;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * One item of a member's notification centre (K-2-22). Kept 6 months (11 §11).
 *
 * @property int $id
 * @property string $public_id
 * @property int $user_id
 * @property NoticeType $type
 * @property array<string, string|int|null> $data
 * @property CarbonImmutable|null $read_at
 * @property CarbonImmutable $created_at
 */
final class MemberNotification extends Model
{
    public const null UPDATED_AT = null;

    protected $table = 'notifications';

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        self::creating(static function (self $notice): void {
            $notice->public_id ??= (string) Str::ulid();
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'type' => NoticeType::class,
            'data' => 'array',
            'read_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }
}
