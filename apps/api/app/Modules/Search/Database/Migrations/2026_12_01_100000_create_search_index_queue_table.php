<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The ads whose change has not reached the search index yet (K-3-02): one row per ad, written
 * when it goes live, changes, leaves the site or is held, deleted once the index has it.
 *
 *   changed_at  the oldest change still waiting: the index's lag is the age of the oldest row
 *   token       new at every change, so a change made while the ad is being indexed keeps its row
 *
 * Not a record of anything: the index can always be rebuilt from `listings` (10 §3.4).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('search_index_queue', function (Blueprint $table): void {
            $table->unsignedBigInteger('listing_id')->primary();
            $table->ulid('token')->unique();
            $table->timestamp('changed_at');

            $table->index('changed_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('search_index_queue');
    }
};
