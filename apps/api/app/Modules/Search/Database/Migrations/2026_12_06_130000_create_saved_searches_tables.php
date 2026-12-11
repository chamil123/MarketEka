<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Saved searches and their alerts (K-4-12, SRC-06, SRC-07; 11 §6).
 *
 * A saved search keeps a results page's address as the API reads it (`address`: words, category,
 * item, place, kind of ad and seller, price and the category's filters), so its alerts run the
 * same search as the page; and the page's address on the website (`path`), for the alert's link.
 * One member saves one address once (`address_hash`). `alerts`: daily or off.
 *
 * `search_alert_deliveries` records each digest sent, with the ads it named, for 90 days.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('saved_searches', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->unsignedBigInteger('user_id');
            $table->json('address');
            $table->char('address_hash', 64);
            $table->string('path', 500);
            $table->string('alerts', 8)->default('daily');
            $table->timestamp('last_notified_at')->nullable();
            $table->timestamp('last_matched_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'address_hash']);
            $table->index(['alerts', 'last_notified_at']);
        });

        Schema::create('search_alert_deliveries', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('saved_search_id');
            $table->json('listing_ids');
            $table->unsignedInteger('found');
            $table->string('channel', 16);
            $table->timestamp('sent_at');

            $table->index(['saved_search_id', 'sent_at']);
            $table->index('sent_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('search_alert_deliveries');
        Schema::dropIfExists('saved_searches');
    }
};
