<?php

declare(strict_types=1);

namespace App\Modules\Identity\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * A staff role (08 §10). `key` is a StaffRole value; labels are translations in the back office.
 *
 * @property int $id
 * @property string $key
 */
class Role extends Model
{
    protected $guarded = ['id'];

    /**
     * @return BelongsToMany<Permission, $this>
     */
    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class, 'permission_role');
    }

    /**
     * @return BelongsToMany<StaffUser, $this>
     */
    public function staff(): BelongsToMany
    {
        return $this->belongsToMany(StaffUser::class, 'role_staff_user');
    }
}
