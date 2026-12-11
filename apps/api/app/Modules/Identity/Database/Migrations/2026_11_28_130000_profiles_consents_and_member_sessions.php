<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * K-1-13 and K-1-14 (11 §3):
 *
 *   - user_profiles: the member's district (more public details come with their features);
 *   - legal_documents: the terms of use and the privacy notice, in versions. A published version
 *     never changes; a change is a new version that members accept again;
 *   - consents: the append-only ledger of what each member agreed to, and when (PDPA, 06 §9);
 *   - member_sessions: each signed-in device (a website session or an app token), for the
 *     member's device list, new-device alerts and signing a device out.
 */
return new class extends Migration
{
    public function up(): void
    {
        // The script a member's name is written in (sinh, taml, latn, mixed), as with all user text.
        Schema::table('users', function (Blueprint $table): void {
            $table->string('display_name_script', 8)->nullable()->after('display_name');
        });

        Schema::create('user_profiles', function (Blueprint $table): void {
            $table->foreignId('user_id')->primary()->constrained('users')->cascadeOnDelete();
            // A Catalogue place (level district); a plain id, no foreign key across modules.
            $table->unsignedBigInteger('district_id')->nullable();
            $table->timestamps();
        });

        Schema::create('legal_documents', function (Blueprint $table): void {
            $table->id();
            $table->string('kind', 16);
            $table->unsignedInteger('version');
            $table->string('status', 16)->default('draft');
            foreach (['en', 'si', 'ta'] as $locale) {
                $table->string("title_{$locale}", 160);
                $table->mediumText("body_{$locale}");
                $table->text("summary_{$locale}")->nullable();
            }
            $table->unsignedBigInteger('created_by');
            $table->unsignedBigInteger('updated_by');
            $table->timestamp('published_at')->nullable();
            $table->unsignedBigInteger('published_by')->nullable();
            $table->timestamps();
            $table->unique(['kind', 'version']);
            $table->index(['kind', 'status', 'version']);
        });

        Schema::create('consents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users');
            $table->string('purpose', 32);
            $table->foreignId('document_id')->nullable()->constrained('legal_documents');
            $table->boolean('granted');
            // Where it was given: web or app.
            $table->string('channel', 8);
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at');
            $table->index(['user_id', 'purpose', 'id']);
        });

        Schema::create('member_sessions', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('kind', 8);
            // For apps: the Sanctum token this device uses.
            $table->unsignedBigInteger('token_id')->nullable()->index();
            // A keyed hash of the device's own id (a long-lived cookie, or the app's device id).
            $table->string('device_hash', 64)->nullable();
            $table->string('device_label', 120);
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamp('created_at');
            $table->timestamp('last_active_at');
            $table->timestamp('reverified_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->index(['user_id', 'revoked_at']);
            $table->index(['user_id', 'device_hash']);
            $table->index('last_active_at');
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE legal_documents ADD CONSTRAINT legal_documents_kind_check CHECK (kind IN ('terms','privacy'))");
            DB::statement("ALTER TABLE legal_documents ADD CONSTRAINT legal_documents_status_check CHECK (status IN ('draft','published'))");
            DB::statement("ALTER TABLE member_sessions ADD CONSTRAINT member_sessions_kind_check CHECK (kind IN ('web','app'))");
            DB::statement("ALTER TABLE consents ADD CONSTRAINT consents_channel_check CHECK (channel IN ('web','app'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('member_sessions');
        Schema::dropIfExists('consents');
        Schema::dropIfExists('legal_documents');
        Schema::dropIfExists('user_profiles');
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('display_name_script');
        });
    }
};
