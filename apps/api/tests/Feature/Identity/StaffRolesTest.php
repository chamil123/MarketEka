<?php

declare(strict_types=1);

use App\Modules\Identity\Contracts\StaffPermission;
use App\Modules\Identity\Contracts\StaffRole;
use App\Modules\Identity\Models\Permission;
use App\Modules\Identity\Models\Role;
use Illuminate\Support\Facades\Gate;

/**
 * Staff roles and their explicit grants, as 08 §10 describes them. The grants are rows inserted by
 * the staff migration; this test is what stops them drifting from the requirements.
 */
it('has exactly the permissions the code knows, and one role per StaffRole', function (): void {
    expect(Permission::query()->orderBy('key')->pluck('key')->all())->toBe(collect(StaffPermission::values())->sort()->values()->all())
        ->and(Role::query()->orderBy('key')->pluck('key')->all())->toBe(collect(StaffRole::cases())->map->value->sort()->values()->all());
});

it('grants each role what 08 §10 gives it, and nothing else', function (StaffRole $role, array $expected): void {
    $granted = Role::query()->where('key', $role->value)->firstOrFail()->permissions()->pluck('key')->sort()->values()->all();

    expect($granted)->toBe(collect($expected)->sort()->values()->all());
})->with([
    'moderator: ads and reports, warn and suspend; no payments or roles' => [StaffRole::Moderator, ['ads.view', 'ads.moderate', 'reports.handle', 'users.view', 'users.sanction', 'businesses.verify']],
    'support: view users, ads and orders, reset sessions; cannot moderate' => [StaffRole::Support, ['ads.view', 'users.view', 'users.sessions_reset', 'billing.orders']],
    'content manager: categories, attributes, places, notices, pages, synonyms' => [StaffRole::ContentManager, ['catalogue.manage', 'locations.manage', 'content.manage']],
    'administrator: all of the above, staff accounts, settings, the health dashboard, prices, free boosts, promo codes and refunds' => [StaffRole::Administrator, [
        'ads.view', 'ads.moderate', 'reports.handle', 'users.view', 'users.sanction', 'users.ban', 'users.sessions_reset',
        'catalogue.manage', 'locations.manage', 'content.manage', 'staff.manage', 'settings.manage', 'health.view', 'businesses.verify',
        'billing.prices', 'billing.grant', 'billing.orders', 'billing.promos', 'billing.refunds', 'billing.payments',
    ]],
    'super administrator: administrator plus flags, roles, audit log, data requests, legal requests' => [StaffRole::SuperAdministrator, StaffPermission::values()],
]);

it('checks every permission on the server through a Gate ability of the same name', function (): void {
    $moderator = staffMember(StaffRole::Moderator);
    $superAdministrator = staffMember(StaffRole::SuperAdministrator);

    foreach (StaffPermission::cases() as $permission) {
        expect(Gate::has($permission->value))->toBeTrue("no Gate ability {$permission->value}")
            ->and(Gate::forUser($superAdministrator)->allows($permission->value))->toBeTrue("super administrator lacks {$permission->value}");
    }

    expect(Gate::forUser($moderator)->allows('ads.moderate'))->toBeTrue()
        ->and(Gate::forUser($moderator)->allows('roles.manage'))->toBeFalse()
        ->and(Gate::forUser($moderator)->allows('audit.view'))->toBeFalse();
});

it('gives a suspended staff member no permission at all', function (): void {
    $staff = staffMember(StaffRole::SuperAdministrator);
    $staff->update(['status' => 'suspended']);

    expect(Gate::forUser($staff->fresh())->allows('audit.view'))->toBeFalse();
});
