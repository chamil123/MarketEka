<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A third size of each photo (K-3-19): 1280 px on its longer side, for the ad page on a phone.
 * The master (2048 px, about 550 KB) is twice the page's image budget (12 §2.2). Photos processed
 * before this have none: their pages fall back to the master.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('listing_media', function (Blueprint $table): void {
            $table->string('screen_key', 160)->nullable()->after('storage_key');
        });
    }

    public function down(): void
    {
        Schema::table('listing_media', function (Blueprint $table): void {
            $table->dropColumn('screen_key');
        });
    }
};
