<?php

declare(strict_types=1);

namespace App\Modules\Identity\Models;

use App\Modules\Identity\Contracts\StaffMember;
use App\Modules\Identity\Contracts\StaffPermission;
use App\Modules\Identity\Contracts\StaffRole;
use App\Modules\Identity\Contracts\StaffStatus;
use App\Modules\Identity\Database\Factories\StaffUserFactory;
use App\Shared\I18n\Locale;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;

/**
 * A back-office account (11 §3). Signs in on the `staff` guard with password plus TOTP.
 *
 * @property int $id
 * @property string $name
 * @property string $email
 * @property string $password
 * @property Locale $locale
 * @property string|null $totp_secret
 * @property CarbonImmutable|null $totp_confirmed_at
 * @property int|null $totp_last_step
 * @property StaffStatus $status
 * @property CarbonImmutable|null $last_login_at
 * @property string|null $last_login_ip
 */
#[Hidden(['password', 'totp_secret', 'totp_last_step', 'remember_token'])]
class StaffUser extends Authenticatable
{
    /** @use HasFactory<StaffUserFactory> */
    use HasFactory;

    protected $guarded = ['id'];

    /** No "remember me" for staff: sessions end after 30 minutes idle (12). */
    protected $rememberTokenName = '';

    /**
     * @return BelongsToMany<Role, $this>
     */
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'role_staff_user')->withPivot('created_at');
    }

    public function hasPermission(StaffPermission $permission): bool
    {
        return in_array($permission, $this->permissions(), true);
    }

    /**
     * The union of the roles' grants. Roles and grants are loaded once per instance; the table
     * query eager-loads them (`roles.permissions`).
     *
     * @return list<StaffPermission>
     */
    public function permissions(): array
    {
        $this->loadMissing('roles.permissions');
        $keys = $this->roles->flatMap(static fn (Role $role) => $role->permissions->pluck('key'))->unique()->all();

        return array_values(array_filter(
            StaffPermission::cases(),
            static fn (StaffPermission $permission): bool => in_array($permission->value, $keys, true),
        ));
    }

    public function isActive(): bool
    {
        return $this->status === StaffStatus::Active;
    }

    public function toMember(): StaffMember
    {
        $this->loadMissing('roles.permissions');
        $roles = array_values(array_filter(
            StaffRole::cases(),
            fn (StaffRole $role): bool => $this->roles->contains('key', $role->value),
        ));

        return new StaffMember(
            id: $this->id,
            name: $this->name,
            email: $this->email,
            status: $this->status,
            locale: $this->locale,
            roles: $roles,
            permissions: $this->permissions(),
            totpEnrolled: $this->totp_confirmed_at !== null,
            lastSignInAt: $this->last_login_at,
        );
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'totp_secret' => 'encrypted',
            'totp_confirmed_at' => 'immutable_datetime',
            'totp_last_step' => 'integer',
            'status' => StaffStatus::class,
            'locale' => Locale::class,
            'last_login_at' => 'immutable_datetime',
        ];
    }
}
