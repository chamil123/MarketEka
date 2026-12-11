<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * How often each search's words were searched, per day (K-3-09): the popular searches offered as
 * the buyer types, and the zero-result searches that show what the dictionary lacks (08 §14).
 *
 * Counts only: no account, address, device or session is stored, and words that look personal
 * (a phone or identity number, an email, a link) are never recorded. Kept 13 months, as product
 * analytics are (11 §13), then deleted (`model:prune`).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('search_query_counts', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('market_id');
            $table->date('day');
            // The words in the search key (K-3-03): one row for every spelling of the same search.
            $table->string('query_key', 100);
            // The words as last typed, in lower case, to offer back.
            $table->string('text', 100);
            $table->string('script', 8);
            $table->unsignedInteger('searches')->default(0);
            // Searches that found at least one ad.
            $table->unsignedInteger('found')->default(0);
            $table->timestamps();

            $table->unique(['market_id', 'day', 'query_key']);
            $table->index(['market_id', 'query_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('search_query_counts');
    }
};
