<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The business a member works for as a manager or an agent of its team (K-5-02, BIZ-03). Business
 * decides who joins and leaves and tells Identity through `Affiliations`; Identity uses it to show
 * the business's "Verified business" badge on the member's ads, profile and chats. Null for
 * everyone else, the business's owner included: an owner's business is on their verification
 * (`user_verifications.business_id`). A plain number, with no foreign key across modules.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->unsignedBigInteger('business_id')->nullable()->after('kind');
            $table->index('business_id');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropIndex(['business_id']);
            $table->dropColumn('business_id');
        });
    }
};
