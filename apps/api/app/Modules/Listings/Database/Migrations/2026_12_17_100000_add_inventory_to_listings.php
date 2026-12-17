<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Inventory status, automatic renewal and scheduling (K-5-07; BIZ-08, BIZ-09, LST-11).
 *
 * - `listings.reserved_at`: the seller (or their team) marked the item reserved for a buyer; it
 *   stays on the site, labelled "Reserved". Null: available. Cleared when it is sold or removed.
 * - `listings.auto_renew`: a business's ad runs again by itself when it ends (BR3: free), up to
 *   `listings.auto_renew.max` times in a row (`auto_renewals`), counted since it was last set on.
 * - `listing_drafts.submit_at`: a finished new ad is sent for review then, by
 *   `listings:submit-scheduled`; `schedule_error` the reason it could not be (an error code).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('listings', function (Blueprint $table): void {
            $table->timestamp('reserved_at')->nullable();
            $table->boolean('auto_renew')->default(false);
            $table->unsignedSmallInteger('auto_renewals')->default(0);
        });
        Schema::table('listing_drafts', function (Blueprint $table): void {
            $table->timestamp('submit_at')->nullable()->index();
            $table->string('schedule_error', 40)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('listings', function (Blueprint $table): void {
            $table->dropColumn(['reserved_at', 'auto_renew', 'auto_renewals']);
        });
        Schema::table('listing_drafts', function (Blueprint $table): void {
            $table->dropIndex(['submit_at']);
            $table->dropColumn(['submit_at', 'schedule_error']);
        });
    }
};
