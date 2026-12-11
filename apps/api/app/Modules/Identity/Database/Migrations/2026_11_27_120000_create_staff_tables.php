<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Back-office accounts, separate from members (11 §3), with roles and explicit permission grants
 * (08 §10). The roles and their grants are reference rows every environment needs, so they are
 * inserted here; tests/Feature/Identity/StaffRolesTest.php checks them against 08 §10 and the
 * StaffPermission enum. Later changes to grants come as new migrations or, once it exists, through
 * the super administrator's roles screen (audited, with a second person).
 *
 * Columns beyond 11 §3: `locale` (the back office's language for this person), `totp_confirmed_at`
 * (set-up finished), `totp_last_step` (so a code cannot be used twice), `last_login_ip`.
 * `password` holds an Argon2id hash (12), under Laravel's column name.
 *
 * `staff_sessions` keeps staff sessions apart from members' `sessions`, so that a member's
 * "sign out everywhere" and session list never touch staff sessions with the same id number.
 */
return new class extends Migration
{
    /** @var array<string, list<string>> role => permissions (08 §10) */
    private const array GRANTS = [
        'moderator' => ['ads.view', 'ads.moderate', 'reports.handle', 'users.view', 'users.sanction'],
        'support' => ['ads.view', 'users.view', 'users.sessions_reset'],
        'content_manager' => ['catalogue.manage', 'locations.manage', 'content.manage'],
        'administrator' => [
            'ads.view', 'ads.moderate', 'reports.handle', 'users.view', 'users.sanction', 'users.ban', 'users.sessions_reset',
            'catalogue.manage', 'locations.manage', 'content.manage', 'staff.manage', 'settings.manage',
        ],
        'super_administrator' => [
            'ads.view', 'ads.moderate', 'reports.handle', 'users.view', 'users.sanction', 'users.ban', 'users.sessions_reset',
            'catalogue.manage', 'locations.manage', 'content.manage', 'staff.manage', 'settings.manage',
            'flags.manage', 'roles.manage', 'audit.view', 'data_requests.handle',
        ],
    ];

    public function up(): void
    {
        Schema::create('staff_users', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 120);
            $table->string('email', 190)->unique();
            $table->string('password');
            $table->string('locale', 2)->default('en');
            $table->text('totp_secret')->nullable();          // encrypted by the application (12)
            $table->timestamp('totp_confirmed_at')->nullable();
            $table->unsignedBigInteger('totp_last_step')->nullable();
            $table->string('status', 16)->default('active');
            $table->timestamp('last_login_at')->nullable();
            $table->string('last_login_ip', 45)->nullable();
            $table->timestamps();
        });

        Schema::create('roles', function (Blueprint $table): void {
            $table->id();
            $table->string('key', 48)->unique();
            $table->timestamps();
        });

        Schema::create('permissions', function (Blueprint $table): void {
            $table->id();
            $table->string('key', 64)->unique();
            $table->timestamps();
        });

        Schema::create('permission_role', function (Blueprint $table): void {
            $table->foreignId('permission_id')->constrained('permissions')->cascadeOnDelete();
            $table->foreignId('role_id')->constrained('roles')->cascadeOnDelete();
            $table->primary(['role_id', 'permission_id']);
        });

        Schema::create('role_staff_user', function (Blueprint $table): void {
            $table->foreignId('role_id')->constrained('roles')->restrictOnDelete();
            $table->foreignId('staff_user_id')->constrained('staff_users')->restrictOnDelete();
            $table->timestamp('created_at')->nullable();
            $table->primary(['staff_user_id', 'role_id']);
        });

        Schema::create('staff_sessions', function (Blueprint $table): void {
            $table->string('id')->primary();
            $table->foreignId('staff_user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE staff_users ADD CONSTRAINT staff_users_status_check CHECK (status IN ('active','suspended'))");
            DB::statement("ALTER TABLE staff_users ADD CONSTRAINT staff_users_locale_check CHECK (locale IN ('en','si','ta'))");
        }

        $now = now();
        $permissions = array_values(array_unique(array_merge(...array_values(self::GRANTS))));
        DB::table('permissions')->insert(array_map(static fn (string $key): array => ['key' => $key, 'created_at' => $now, 'updated_at' => $now], $permissions));
        DB::table('roles')->insert(array_map(static fn (string $key): array => ['key' => $key, 'created_at' => $now, 'updated_at' => $now], array_keys(self::GRANTS)));

        $permissionIds = DB::table('permissions')->pluck('id', 'key');
        $roleIds = DB::table('roles')->pluck('id', 'key');
        foreach (self::GRANTS as $role => $keys) {
            DB::table('permission_role')->insert(array_map(
                static fn (string $key): array => ['role_id' => $roleIds[$role], 'permission_id' => $permissionIds[$key]],
                $keys,
            ));
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_sessions');
        Schema::dropIfExists('role_staff_user');
        Schema::dropIfExists('permission_role');
        Schema::dropIfExists('permissions');
        Schema::dropIfExists('roles');
        Schema::dropIfExists('staff_users');
    }
};
