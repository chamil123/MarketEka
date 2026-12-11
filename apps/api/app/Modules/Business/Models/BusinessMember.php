<?php

declare(strict_types=1);

namespace App\Modules\Business\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Who acts for a business (11 §9): its owner now; managers and agents with K-5-02.
 *
 * @property int $id
 * @property int $business_id
 * @property int $user_id
 * @property string $role owner, manager or agent
 * @property CarbonImmutable|null $created_at
 */
final class BusinessMember extends Model
{
    public const string OWNER = 'owner';

    public const null UPDATED_AT = null;

    protected $table = 'business_members';

    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['business_id' => 'integer', 'user_id' => 'integer', 'created_at' => 'immutable_datetime'];
    }
}
