<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Members sign in by phone (K-1-11, 11 §3): Laravel's starting `users` table becomes the member
 * table, with phones, sign-in identities and one-time-code challenges.
 *
 * - `users`: a non-sequential `public_id` for the API (12: public ids are non-sequential), market,
 *   display name, optional email, language, kind, status, trust level, soft delete. Members have
 *   no password: they sign in by code (Google and email arrive with K-1-12).
 * - `user_phones`: numbers a member has proved they control; one active owner per number, through
 *   a unique generated column, because MySQL has no partial unique index.
 * - `otp_challenges`: codes are stored as keyed hashes, never in clear; kept 30 days (11 §3).
 * `market_id` and `primary_phone_id` are plain numbers: no foreign key across modules.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('public_id', 26)->nullable()->unique()->after('id');
            $table->unsignedBigInteger('market_id')->nullable()->after('public_id');
            $table->string('display_name', 80)->nullable();
            $table->unsignedBigInteger('primary_phone_id')->nullable();
            $table->string('locale', 2)->default('en');
            $table->string('kind', 16)->default('private');
            $table->string('status', 16)->default('active')->index();
            $table->unsignedTinyInteger('trust_level')->default(0);
            $table->timestamp('last_seen_at')->nullable();
            $table->softDeletes();
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->string('email')->nullable()->change();
        });
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn(['name', 'password', 'remember_token']);
        });

        foreach (DB::table('users')->whereNull('public_id')->pluck('id') as $id) {
            DB::table('users')->where('id', $id)->update(['public_id' => (string) Str::ulid()]);
        }

        Schema::create('user_phones', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users');
            $table->string('e164', 16);
            $table->timestamp('verified_at')->nullable();
            $table->string('verified_via', 16)->nullable();
            $table->boolean('is_primary')->default(false);
            $table->timestamp('released_at')->nullable();
            $table->timestamps();
            // One active owner per number: e164 while not released, null once released.
            $table->string('active_e164', 16)->nullable()->storedAs('CASE WHEN released_at IS NULL THEN e164 END')->unique();
            $table->index('e164');
        });

        Schema::create('user_identities', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users');
            $table->string('provider', 16);
            $table->string('provider_uid', 191);
            $table->timestamp('created_at')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->unique(['provider', 'provider_uid']);
        });

        Schema::create('otp_challenges', function (Blueprint $table): void {
            $table->id();
            $table->string('destination_hash', 64);
            $table->string('channel', 16)->nullable();
            $table->string('code_hash', 64);
            $table->string('purpose', 16);
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('expires_at');
            $table->timestamp('consumed_at')->nullable();
            $table->string('ip', 45)->nullable();
            $table->string('device_id', 64)->nullable();
            $table->unsignedInteger('cost_minor')->default(0);
            $table->timestamp('created_at')->nullable();
            $table->index(['destination_hash', 'created_at']);
            $table->index('expires_at');
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE users ADD CONSTRAINT users_kind_check CHECK (kind IN ('private','trader'))");
            DB::statement("ALTER TABLE users ADD CONSTRAINT users_status_check CHECK (status IN ('active','suspended','banned','deleted'))");
            DB::statement("ALTER TABLE users ADD CONSTRAINT users_locale_check CHECK (locale IN ('en','si','ta'))");
            DB::statement("ALTER TABLE user_phones ADD CONSTRAINT user_phones_via_check CHECK (verified_via IS NULL OR verified_via IN ('whatsapp','sms'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('otp_challenges');
        Schema::dropIfExists('user_identities');
        Schema::dropIfExists('user_phones');
        Schema::table('users', function (Blueprint $table): void {
            $table->string('name')->default('');
            $table->string('password')->default('');
            $table->rememberToken();
        });
        Schema::table('users', function (Blueprint $table): void {
            $table->dropUnique(['public_id']);
            $table->dropIndex(['status']);
            $table->dropSoftDeletes();
            $table->dropColumn(['public_id', 'market_id', 'display_name', 'primary_phone_id', 'locale', 'kind', 'status', 'trust_level', 'last_seen_at']);
        });
    }
};
