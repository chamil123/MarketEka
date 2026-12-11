<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Editing an ad (K-2-14): the change is a draft of the posting wizard, filled from the ad, and
 * applied to it when the seller saves. One such draft per ad.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('listing_drafts', function (Blueprint $table): void {
            $table->foreignId('listing_id')->nullable()->after('user_id')->unique()->constrained('listings')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('listing_drafts', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('listing_id');
        });
    }
};
