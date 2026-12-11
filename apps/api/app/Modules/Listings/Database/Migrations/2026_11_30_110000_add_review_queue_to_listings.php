<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Which moderation queue an ad waits in (K-2-17, MODERATION.md §2): high risk, new sellers or the
 * rest, set by the risk rules with `risk_score` each time the ad is sent for review. Empty while
 * the rules have not looked at it yet.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('listings', function (Blueprint $table): void {
            $table->string('review_queue', 12)->nullable()->after('risk_score');
            $table->index(['status', 'review_queue']);
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE listings ADD CONSTRAINT listings_review_queue_check CHECK (review_queue IS NULL OR review_queue IN ('high_risk','new_seller','standard'))");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE listings DROP CHECK listings_review_queue_check');
        }
        Schema::table('listings', function (Blueprint $table): void {
            $table->dropIndex(['status', 'review_queue']);
            $table->dropColumn('review_queue');
        });
    }
};
