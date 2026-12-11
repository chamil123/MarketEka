<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The ads' retention (K-4-19; 11 §5): when an ended ad was anonymised, and the figures rolled up
 * to months after 24 months.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('listings', function (Blueprint $table): void {
            // Its text, contact numbers and private details emptied, 24 months after it ended.
            $table->timestamp('anonymised_at')->nullable();
        });

        Schema::create('listing_monthly_stats', function (Blueprint $table): void {
            $table->unsignedBigInteger('listing_id');
            // The month's first day, in the market's time zone.
            $table->date('month');
            $table->unsignedInteger('views')->default(0);
            $table->unsignedInteger('reveals')->default(0);
            $table->unsignedInteger('whatsapp_clicks')->default(0);
            $table->unsignedInteger('chats')->default(0);
            $table->integer('favourites')->default(0);
            $table->primary(['listing_id', 'month']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('listing_monthly_stats');
        Schema::table('listings', function (Blueprint $table): void {
            $table->dropColumn('anonymised_at');
        });
    }
};
