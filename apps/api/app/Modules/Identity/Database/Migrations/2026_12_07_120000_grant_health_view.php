<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * A new permission, `health.view` (K-4-22, ADM-08): the marketplace health dashboard. Administrators
 * and the super administrator hold it: the figures span moderation, members and search, and are
 * for running the marketplace. tests/Feature/Identity/StaffRolesTest.php checks the grants.
 */
return new class extends Migration
{
    private const string PERMISSION = 'health.view';

    private const array ROLES = ['administrator', 'super_administrator'];

    public function up(): void
    {
        $now = now();
        DB::table('permissions')->insertOrIgnore(['key' => self::PERMISSION, 'created_at' => $now, 'updated_at' => $now]);
        $permissionId = DB::table('permissions')->where('key', self::PERMISSION)->value('id');
        if ($permissionId === null) {
            return;
        }
        foreach (DB::table('roles')->whereIn('key', self::ROLES)->pluck('id') as $roleId) {
            DB::table('permission_role')->insertOrIgnore(['role_id' => $roleId, 'permission_id' => $permissionId]);
        }
    }

    public function down(): void
    {
        // The grants go with the permission (cascade).
        DB::table('permissions')->where('key', self::PERMISSION)->delete();
    }
};
