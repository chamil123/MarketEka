<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A safety notice's title in three languages (K-4-10): the heading of its page in the safety
 * centre ("Buying a vehicle"). From the policy pack (data/policy); null until it is imported again.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('safety_notices', function (Blueprint $table): void {
            $table->string('title_en', 120)->nullable()->after('key');
            $table->string('title_si', 120)->nullable()->after('title_en');
            $table->string('title_ta', 120)->nullable()->after('title_si');
        });
    }

    public function down(): void
    {
        Schema::table('safety_notices', function (Blueprint $table): void {
            $table->dropColumn(['title_en', 'title_si', 'title_ta']);
        });
    }
};
