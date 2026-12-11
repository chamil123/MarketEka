<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Paid placements on the ad (K-6-01, K-6-06; 13 §4.1): when it was last bumped (its own time,
 * apart from `published_at`, for the "newest" order) and until when it is a Top ad, Urgent or
 * Featured. Billing's `listing_promotions` keeps what was sold; these are what is shown.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('listings', function (Blueprint $table): void {
            $table->timestamp('bumped_at')->nullable();
            $table->timestamp('top_until')->nullable();
            $table->timestamp('urgent_until')->nullable();
            $table->timestamp('featured_until')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('listings', function (Blueprint $table): void {
            $table->dropColumn(['bumped_at', 'top_until', 'urgent_until', 'featured_until']);
        });
    }
};
