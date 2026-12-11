<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A block on new ads that also takes the member's ads off the site while it lasts (MODERATION.md
 * §4: "5 strikes: no new ads for 30 days; live ads paused"). The ads are held, not changed: they
 * come back by themselves when the block ends.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sanctions', function (Blueprint $table): void {
            $table->boolean('pauses_ads')->default(false)->after('type');
        });
    }

    public function down(): void
    {
        Schema::table('sanctions', function (Blueprint $table): void {
            $table->dropColumn('pauses_ads');
        });
    }
};
