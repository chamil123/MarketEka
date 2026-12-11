<?php

declare(strict_types=1);

namespace App\Modules\Identity\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A phone number a member proved they control (11 §3): the only numbers allowed on ads (BR5).
 *
 * @property int $id
 * @property int $user_id
 * @property string $e164
 * @property CarbonImmutable|null $verified_at
 * @property string|null $verified_via
 * @property bool $is_primary
 * @property CarbonImmutable|null $released_at
 */
final class UserPhone extends Model
{
    protected $table = 'user_phones';

    protected $guarded = ['id', 'active_e164'];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['verified_at' => 'immutable_datetime', 'released_at' => 'immutable_datetime', 'is_primary' => 'boolean'];
    }
}
