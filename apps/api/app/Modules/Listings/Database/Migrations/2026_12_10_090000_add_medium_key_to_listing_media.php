<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A fourth size of each photo (10 Dec 2026): 800 px on its longer side. Most phones need about
 * 720 px for the ad page's photo, and took the 1280 px one (about 190 KB) for want of a smaller
 * size; this one is about 60 KB. Photos processed before it have none until
 * `listings:photo-sizes` makes it; until then their pages offer the sizes they have.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('listing_media', function (Blueprint $table): void {
            $table->string('medium_key', 160)->nullable()->after('screen_key');
        });
    }

    public function down(): void
    {
        Schema::table('listing_media', function (Blueprint $table): void {
            $table->dropColumn('medium_key');
        });
    }
};
