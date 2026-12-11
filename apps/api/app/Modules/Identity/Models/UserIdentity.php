<?php

declare(strict_types=1);

namespace App\Modules\Identity\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * A way a member signs in (11 §3): provider `phone` (the E.164 number), later `google`, `email`.
 *
 * @property int $id
 * @property int $user_id
 * @property string $provider
 * @property string $provider_uid
 * @property CarbonImmutable|null $last_used_at
 */
final class UserIdentity extends Model
{
    public const null UPDATED_AT = null;

    protected $table = 'user_identities';

    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['last_used_at' => 'immutable_datetime'];
    }
}
