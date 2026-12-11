<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * When the member last opened a saved search (K-4-19; 11 §6): one unused for 12 months is removed
 * by the retention job.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('saved_searches', function (Blueprint $table): void {
            $table->timestamp('last_opened_at')->nullable()->after('last_matched_at');
        });
    }

    public function down(): void
    {
        Schema::table('saved_searches', function (Blueprint $table): void {
            $table->dropColumn('last_opened_at');
        });
    }
};
