<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Contracts\StaffAccounts;
use App\Modules\Identity\Contracts\StaffMember;
use App\Modules\Identity\Contracts\StaffPermission;
use App\Modules\Identity\Contracts\StaffRole;
use App\Modules\Identity\Contracts\StaffStatus;
use App\Modules\Identity\Contracts\SuspendOutcome;
use App\Modules\Identity\Models\Role;
use App\Modules\Identity\Models\StaffUser;
use App\Shared\Audit\Actor;
use App\Shared\Audit\AuditLog;
use App\Shared\I18n\Locale;
use App\Shared\Table\TableQuery;
use App\Shared\Table\TableResult;
use DomainException;
use Illuminate\Support\Facades\DB;

final class EloquentStaffAccounts implements StaffAccounts
{
    public function __construct(private readonly AuditLog $audit) {}

    public function find(int $id): ?StaffMember
    {
        return StaffUser::query()->with('roles.permissions')->find($id)?->toMember();
    }

    public function names(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        /** @var array<int, string> $names */
        $names = StaffUser::query()->whereIn('id', array_values(array_unique($ids)))->pluck('name', 'id')->all();

        return $names;
    }

    public function table(TableQuery $query): TableResult
    {
        $staff = StaffUser::query()->with('roles.permissions');
        $query->applySearch($staff, ['name', 'email']);

        if (($role = $query->filter('role')) !== null) {
            $staff->whereHas('roles', static fn ($roles) => $roles->where('key', $role));
        }
        if (($status = StaffStatus::tryFrom((string) $query->filter('status'))) !== null) {
            $staff->where('status', $status->value);
        }

        $query->applySort($staff, ['name' => 'name', 'email' => 'email', 'last_sign_in_at' => 'last_login_at']);

        return $query->paginate($staff, static fn (StaffUser $user): StaffMember => $user->toMember());
    }

    public function create(string $name, string $email, #[\SensitiveParameter] string $password, array $roles, Locale $locale = Locale::English, ?int $byStaffId = null): StaffMember
    {
        $email = mb_strtolower(trim($email));

        return DB::transaction(function () use ($name, $email, $password, $roles, $locale, $byStaffId): StaffMember {
            if (StaffUser::query()->where('email', $email)->exists()) {
                throw new DomainException("A staff account with the email {$email} already exists.");
            }

            foreach ($roles as $role) {
                $limit = $role->maxHolders();
                if ($limit !== null && Role::query()->where('key', $role->value)->lockForUpdate()->first()?->staff()->count() >= $limit) {
                    throw new DomainException("The role {$role->value} is limited to {$limit} people, and that many already hold it.");
                }
            }

            $staff = StaffUser::query()->create([
                'name' => trim($name),
                'email' => $email,
                'password' => $password,
                'locale' => $locale,
                'status' => StaffStatus::Active,
            ]);
            $roleIds = Role::query()->whereIn('key', array_map(static fn (StaffRole $r): string => $r->value, $roles))->pluck('id');
            $staff->roles()->attach($roleIds, ['created_at' => now()]);

            $this->audit->record('staff.account.created', 'staff_user', $staff->id, after: [
                'name' => $staff->name,
                'email' => $staff->email,
                'roles' => array_map(static fn (StaffRole $r): string => $r->value, $roles),
            ], actor: $byStaffId === null ? Actor::system() : Actor::staff($byStaffId));

            return $staff->toMember();
        });
    }

    public function setLocale(int $id, Locale $locale): void
    {
        StaffUser::query()->whereKey($id)->update(['locale' => $locale->value]);
    }

    public function suspend(int $id, int $byStaffId, string $reason): SuspendOutcome
    {
        $target = StaffUser::query()->with('roles.permissions')->find($id);
        $by = StaffUser::query()->with('roles.permissions')->find($byStaffId);

        $outcome = match (true) {
            $target === null || $by === null => SuspendOutcome::NotFound,
            $target->id === $by->id => SuspendOutcome::Self,
            $target->status === StaffStatus::Suspended => SuspendOutcome::AlreadySuspended,
            array_diff(self::keys($target->permissions()), self::keys($by->permissions())) !== [] => SuspendOutcome::Outranks,
            default => null,
        };
        if ($outcome !== null) {
            return $outcome;
        }

        /** @var StaffUser $target */
        $target->status = StaffStatus::Suspended;
        $target->save();
        $this->audit->record('staff.account.suspended', 'staff_user', $target->id,
            before: ['status' => StaffStatus::Active->value], after: ['status' => StaffStatus::Suspended->value],
            reason: $reason, actor: Actor::staff($byStaffId));

        return SuspendOutcome::Suspended;
    }

    /**
     * @param  list<StaffPermission>  $permissions
     * @return list<string>
     */
    private static function keys(array $permissions): array
    {
        return array_map(static fn (StaffPermission $p): string => $p->value, $permissions);
    }
}
