<?php

declare(strict_types=1);

namespace App\Modules\Business\Models;

use App\Modules\Business\Contracts\TeamRole;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Who acts for a business (11 §9): its owner, and the managers and agents of its team (K-5-02).
 * One row per member at most (one business at a time); a membership that ends is deleted.
 *
 * @property int $id
 * @property int $business_id
 * @property int $user_id
 * @property string $role owner, manager or agent
 * @property int|null $invited_by the owner who invited them; null for the owner
 * @property CarbonImmutable|null $created_at when they joined
 */
final class BusinessMember extends Model
{
    public const string OWNER = 'owner';

    public const null UPDATED_AT = null;

    protected $table = 'business_members';

    protected $guarded = ['id'];

    public function teamRole(): TeamRole
    {
        return TeamRole::from($this->role);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['business_id' => 'integer', 'user_id' => 'integer', 'invited_by' => 'integer', 'created_at' => 'immutable_datetime'];
    }
}
