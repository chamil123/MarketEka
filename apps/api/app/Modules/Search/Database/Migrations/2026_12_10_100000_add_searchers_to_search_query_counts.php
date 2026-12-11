<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Different searchers, not searches (security review, 9 Dec 2026): a popular search is offered
 * back only when enough different people found ads with it, so one person repeating a search
 * cannot put words into everyone's suggestions. Still no record of who: a searcher is counted
 * once a day through a keyed hash kept in the cache until the day ends.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('search_query_counts', function (Blueprint $table): void {
            // Different searchers that day whose search found ads.
            $table->unsignedInteger('found_by')->default(0)->after('found');
        });
    }

    public function down(): void
    {
        Schema::table('search_query_counts', function (Blueprint $table): void {
            $table->dropColumn('found_by');
        });
    }
};
