<?php

declare(strict_types=1);

namespace App\Modules\Identity\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * One one-time code sent (11 §3). The code is kept only as a keyed hash. Deleted after 30 days.
 *
 * @property int $id
 * @property string $destination_hash
 * @property string|null $channel
 * @property string $code_hash
 * @property string $purpose
 * @property int $attempts
 * @property CarbonImmutable $expires_at
 * @property CarbonImmutable|null $consumed_at
 * @property string|null $ip
 * @property int $cost_minor
 * @property CarbonImmutable|null $created_at
 */
final class OtpChallenge extends Model
{
    public const null UPDATED_AT = null;

    protected $table = 'otp_challenges';

    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'attempts' => 'integer',
            'cost_minor' => 'integer',
            'expires_at' => 'immutable_datetime',
            'consumed_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }
}
