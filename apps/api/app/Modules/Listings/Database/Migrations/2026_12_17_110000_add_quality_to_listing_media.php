<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * How dark and how blurred a photo looks (K-7-05), measured as it is processed: brightness, light,
 * contrast and sharpness (App\Shared\Media\ImageQuality). Numbers, not a verdict: the limits that
 * make the advice to the seller are configuration, so they can change without reading photos
 * again. Null for photos processed before, and while the advice is switched off.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('listing_media', function (Blueprint $table): void {
            $table->json('quality')->nullable()->after('phash');
        });
    }

    public function down(): void
    {
        Schema::table('listing_media', function (Blueprint $table): void {
            $table->dropColumn('quality');
        });
    }
};
