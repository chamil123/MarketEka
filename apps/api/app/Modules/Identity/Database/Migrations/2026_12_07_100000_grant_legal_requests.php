<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * A new permission, `legal.handle` (K-4-20, TRS-12): requests from the police, a court or another
 * authority, their takedowns, copies of data and legal holds. Only the super administrator holds
 * it (09 §6 "legal holds"; MODERATION.md §6: such requests go to the owner).
 * tests/Feature/Identity/StaffRolesTest.php checks the grants.
 */
return new class extends Migration
{
    private const string PERMISSION = 'legal.handle';

    private const string ROLE = 'super_administrator';

    public function up(): void
    {
        $now = now();
        DB::table('permissions')->insertOrIgnore(['key' => self::PERMISSION, 'created_at' => $now, 'updated_at' => $now]);
        $permissionId = DB::table('permissions')->where('key', self::PERMISSION)->value('id');
        $roleId = DB::table('roles')->where('key', self::ROLE)->value('id');
        if ($permissionId !== null && $roleId !== null) {
            DB::table('permission_role')->insertOrIgnore(['role_id' => $roleId, 'permission_id' => $permissionId]);
        }
    }

    public function down(): void
    {
        // The grant goes with the permission (cascade).
        DB::table('permissions')->where('key', self::PERMISSION)->delete();
    }
};
