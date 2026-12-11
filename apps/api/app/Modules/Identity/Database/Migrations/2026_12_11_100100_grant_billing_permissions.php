<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Billing's permissions (K-6-01, K-6-02) [A]: administrators publish prices and give boosts;
 * support also sees orders, to answer members' questions about them.
 */
return new class extends Migration
{
    private const array GRANTS = [
        'billing.prices' => ['administrator', 'super_administrator'],
        'billing.grant' => ['administrator', 'super_administrator'],
        'billing.orders' => ['support', 'administrator', 'super_administrator'],
    ];

    public function up(): void
    {
        $now = now();
        foreach (self::GRANTS as $permission => $roles) {
            DB::table('permissions')->insertOrIgnore(['key' => $permission, 'created_at' => $now, 'updated_at' => $now]);
            $permissionId = DB::table('permissions')->where('key', $permission)->value('id');
            if ($permissionId === null) {
                continue;
            }
            foreach (DB::table('roles')->whereIn('key', $roles)->pluck('id') as $roleId) {
                DB::table('permission_role')->insertOrIgnore(['role_id' => $roleId, 'permission_id' => $permissionId]);
            }
        }
    }

    public function down(): void
    {
        // The grants go with the permissions (cascade).
        DB::table('permissions')->whereIn('key', array_keys(self::GRANTS))->delete();
    }
};
