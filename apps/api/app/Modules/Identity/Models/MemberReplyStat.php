<?php

declare(strict_types=1);

namespace App\Modules\Identity\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * A member's reply facts (K-4-09): replaced every night as a whole.
 *
 * @property int $user_id
 * @property int $conversations
 * @property int $replied
 * @property int|null $typical_seconds
 * @property CarbonImmutable $computed_at
 */
final class MemberReplyStat extends Model
{
    public $timestamps = false;

    public $incrementing = false;

    protected $table = 'member_reply_stats';

    protected $primaryKey = 'user_id';

    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['user_id' => 'integer', 'conversations' => 'integer', 'replied' => 'integer', 'typical_seconds' => 'integer', 'computed_at' => 'immutable_datetime'];
    }
}
