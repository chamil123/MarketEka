<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The ads a member opened lately (K-4-15, SRC-10; 11 §6 `recently_viewed`): one row an ad, moved
 * to the top when opened again, at most `search.recently_viewed.max` a member, each kept
 * the period `recently_viewed` of config/retention.php. The ad's public id is kept beside its id, as for saved ads.
 * Members and ads are plain numbers, with no foreign key across modules. A guest's are kept on
 * their own device, never here.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recently_viewed', function (Blueprint $table): void {
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('listing_id');
            $table->char('listing_public_id', 26);
            $table->timestamp('viewed_at');

            $table->primary(['user_id', 'listing_id']);
            $table->index(['user_id', 'viewed_at']);
            $table->index('viewed_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recently_viewed');
    }
};
