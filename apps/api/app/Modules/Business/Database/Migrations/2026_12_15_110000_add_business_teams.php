<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Teams (K-5-02, BIZ-03; 11 §9): the managers and agents who work for a verified business, and the
 * invitations its owner sends them.
 *
 * `business_members`:
 * - `invited_by`: the owner who invited the member; null for the owner's own row.
 * - `created_at` is when they joined. A membership that ends (the member left, was removed, or the
 *   business closed) is deleted; the audit log keeps who joined and left, and when [A].
 * - `user_id` becomes unique: one business per member at a time, as its owner or in its team [A].
 *
 * `business_invitations`: an invitation by phone number, answered by whoever signs in with that
 * number verified. The number is kept only as a keyed hash (`phone_hash`, as outbound messages
 * and one-time codes keep theirs) and as the owner sees it, masked (`phone_masked`, 077 ••• 4567).
 * `status` pending, accepted, declined or cancelled; a pending one past `expires_at` has expired.
 * `user_id` is the member who answered. Deleted 30 days after it ended (config/retention.php
 * `team_invitations`).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('business_members', function (Blueprint $table): void {
            $table->unsignedBigInteger('invited_by')->nullable()->after('role');
        });
        Schema::table('business_members', function (Blueprint $table): void {
            $table->dropIndex(['user_id']);
            $table->unique('user_id');
        });

        Schema::create('business_invitations', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->string('phone_hash', 64);
            $table->string('phone_masked', 16);
            // manager, agent
            $table->string('role', 12);
            $table->unsignedBigInteger('invited_by');
            // pending, accepted, declined, cancelled
            $table->string('status', 12)->default('pending');
            $table->timestamp('expires_at');
            $table->timestamp('responded_at')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->timestamps();

            $table->index(['phone_hash', 'status']);
            $table->index(['business_id', 'status']);
            $table->index('invited_by');
            $table->index('user_id');
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE business_invitations ADD CONSTRAINT business_invitations_role_check CHECK (role IN ('manager','agent'))");
            DB::statement("ALTER TABLE business_invitations ADD CONSTRAINT business_invitations_status_check CHECK (status IN ('pending','accepted','declined','cancelled'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('business_invitations');
        Schema::table('business_members', function (Blueprint $table): void {
            $table->dropUnique(['user_id']);
            $table->index('user_id');
        });
        Schema::table('business_members', function (Blueprint $table): void {
            $table->dropColumn('invited_by');
        });
    }
};
