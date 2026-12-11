<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Businesses (11 §9; K-5-01, BIZ-01): the business a member applies for, with the name and
 * registration number staff check against its papers, and where its verification stands. The
 * papers and the decision are Identity's (`user_verifications`); this keeps a copy of the outcome
 * for the business's own pages. The shop page's columns (logo, hours, branches) come with K-5-03.
 *
 * `business_members` says who acts for a business: one owner now; managers and agents come with
 * K-5-02. Members are plain numbers, with no foreign key across modules.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('businesses', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->unsignedBigInteger('market_id');
            $table->unsignedBigInteger('owner_user_id')->unique();
            $table->string('name', 160);
            $table->string('slug', 180);
            // sole_proprietorship, partnership, company
            $table->string('type', 24);
            $table->string('registration_no', 40);
            $table->unsignedBigInteger('city_id')->nullable();
            // none, pending, verified, rejected, revoked
            $table->string('verification_status', 12)->default('none');
            $table->timestamp('verified_at')->nullable();
            // active, closed
            $table->string('status', 12)->default('active');
            $table->timestamps();

            $table->index(['market_id', 'verification_status']);
            $table->index('slug');
        });

        Schema::create('business_members', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->unsignedBigInteger('user_id');
            // owner, manager, agent
            $table->string('role', 12);
            $table->timestamp('created_at')->nullable();

            $table->unique(['business_id', 'user_id']);
            $table->index('user_id');
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE businesses ADD CONSTRAINT businesses_verification_check CHECK (verification_status IN ('none','pending','verified','rejected','revoked'))");
            DB::statement("ALTER TABLE businesses ADD CONSTRAINT businesses_status_check CHECK (status IN ('active','closed'))");
            DB::statement("ALTER TABLE business_members ADD CONSTRAINT business_members_role_check CHECK (role IN ('owner','manager','agent'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('business_members');
        Schema::dropIfExists('businesses');
    }
};
