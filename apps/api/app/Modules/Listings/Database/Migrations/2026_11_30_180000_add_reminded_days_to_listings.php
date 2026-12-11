<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The last reminder sent before an ad ends (K-2-15, FR-L6), as the days that were left (5, then
 * 1), so each is sent once. Cleared when the ad's lifetime starts again (approval, renewal).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('listings', function (Blueprint $table): void {
            $table->unsignedTinyInteger('reminded_days')->nullable()->after('expires_at');
        });
    }

    public function down(): void
    {
        Schema::table('listings', function (Blueprint $table): void {
            $table->dropColumn('reminded_days');
        });
    }
};
