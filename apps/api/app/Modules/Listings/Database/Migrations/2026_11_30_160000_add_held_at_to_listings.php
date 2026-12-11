<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Since when an ad is held off the site because its seller's account is suspended or banned
 * (K-2-21). The ad keeps its status, so lifting the suspension puts it back as it was; while held
 * it is hidden from buyers, its number is not shown, and search leaves it out (K-3).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('listings', function (Blueprint $table): void {
            $table->timestamp('held_at')->nullable()->after('review_queue');
        });
    }

    public function down(): void
    {
        Schema::table('listings', function (Blueprint $table): void {
            $table->dropColumn('held_at');
        });
    }
};
