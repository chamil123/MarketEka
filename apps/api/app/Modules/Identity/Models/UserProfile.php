<?php

declare(strict_types=1);

namespace App\Modules\Identity\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A member's optional details (11 §3 user_profiles, ACC-04). For now the district they are in,
 * which will pre-fill the place of their ads and searches.
 *
 * @property int $user_id
 * @property int|null $district_id
 */
final class UserProfile extends Model
{
    protected $primaryKey = 'user_id';

    public $incrementing = false;

    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['user_id' => 'integer', 'district_id' => 'integer'];
    }
}
