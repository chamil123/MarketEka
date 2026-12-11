<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ads a member saved (K-4-11, BUY-01; 11 §6): one row each, the newest first in their list. The
 * ad's public id is kept beside its id, so the website can ask which ads on a page are saved
 * without reading the ads; the price when it was saved, for price-drop alerts (BUY-03, R2).
 * Members and ads are plain numbers, with no foreign key across modules.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('favourites', function (Blueprint $table): void {
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('listing_id');
            $table->char('listing_public_id', 26);
            $table->unsignedBigInteger('price_at_save_minor')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->primary(['user_id', 'listing_id']);
            $table->index('listing_id');
            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('favourites');
    }
};
