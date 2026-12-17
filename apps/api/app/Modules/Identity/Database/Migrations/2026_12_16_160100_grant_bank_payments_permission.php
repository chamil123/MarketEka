<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Bank transfers (K-6-13) [A]: an administrator records that a transfer for an order reached
 * Marketeka's account (`billing.payments`). Seeing orders (`billing.orders`) is not enough: this
 * delivers a paid plan and writes revenue to the ledger.
 */
return new class extends Migration
{
    private const array GRANTS = [
        'billing.payments' => ['administrator', 'super_administrator'],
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
        // The grants go with the permission (cascade).
        DB::table('permissions')->whereIn('key', array_keys(self::GRANTS))->delete();
    }
};
