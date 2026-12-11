<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * A new permission, `businesses.verify` (K-5-01, BIZ-01): checking a business's papers and
 * deciding its "Verified business" badge. Moderators, administrators and the super administrator
 * hold it [A]: it is a trust decision, like an ad's, but the papers are private, so support staff
 * do not. tests/Feature/Identity/StaffRolesTest.php checks the grants.
 */
return new class extends Migration
{
    private const string PERMISSION = 'businesses.verify';

    private const array ROLES = ['moderator', 'administrator', 'super_administrator'];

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
