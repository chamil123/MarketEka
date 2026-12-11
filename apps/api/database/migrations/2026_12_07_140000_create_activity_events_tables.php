<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Product analytics (K-4-25; 08 §14; 11 `activity_events`), kept by Shared: the events of every
 * part of the product, not of one module.
 *
 * `activity_events`: one row an event, as config/analytics.php allows it. `anon_id` is a random id
 * the website makes for one browser tab (gone when the tab closes), so the steps of one visit can be
 * followed; never a cookie, an account, a number or an address. `user_id` is kept empty [A]: the
 * questions of 08 §14 need no account. `value` repeats the event's measure, for percentiles.
 * Raw rows are kept 13 months (config/retention.php `activity_events`), then only `activity_daily`:
 * how many events of each name a day.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activity_events', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 40);
            $table->timestamp('occurred_at');
            $table->timestamp('received_at');
            $table->string('platform', 8);
            $table->string('anon_id', 32)->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->decimal('value', 14, 3)->nullable();
            $table->json('props');

            $table->index(['name', 'occurred_at']);
            $table->index('occurred_at');
        });

        Schema::create('activity_daily', function (Blueprint $table): void {
            $table->id();
            $table->date('day');
            $table->string('name', 40);
            $table->unsignedInteger('events');

            $table->unique(['day', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_daily');
        Schema::dropIfExists('activity_events');
    }
};
