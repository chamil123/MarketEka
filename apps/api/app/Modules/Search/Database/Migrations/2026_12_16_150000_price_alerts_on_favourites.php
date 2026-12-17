<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Price-drop alerts on saved ads (K-5-16, BUY-03): the lowest price the member was told of, and
 * when, so they hear of a lower one once and not of the same one twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('favourites', function (Blueprint $table): void {
            $table->unsignedBigInteger('price_alerted_minor')->nullable()->after('price_at_save_minor');
            $table->timestamp('price_alerted_at')->nullable()->after('price_alerted_minor');
        });
    }

    public function down(): void
    {
        Schema::table('favourites', function (Blueprint $table): void {
            $table->dropColumn(['price_alerted_minor', 'price_alerted_at']);
        });
    }
};
