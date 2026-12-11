<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Each ad's figures by day (K-4-16, BIZ-04; 11 §5 `listing_daily_stats`), what its seller sees on
 * My ads. A row is made the first time something is counted that day; the totals are the sum of
 * the rows, so no row of `listings` is written per view [A]. `favourites` is saves less removals,
 * so a day can be below zero. Search impressions and shares wait for R2.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('listing_daily_stats', function (Blueprint $table): void {
            $table->unsignedBigInteger('listing_id');
            // The day in the market's time zone.
            $table->date('date');
            $table->unsignedInteger('views')->default(0);
            $table->unsignedInteger('reveals')->default(0);
            $table->unsignedInteger('whatsapp_clicks')->default(0);
            $table->unsignedInteger('chats')->default(0);
            $table->integer('favourites')->default(0);

            $table->primary(['listing_id', 'date']);
            $table->index('date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('listing_daily_stats');
    }
};
