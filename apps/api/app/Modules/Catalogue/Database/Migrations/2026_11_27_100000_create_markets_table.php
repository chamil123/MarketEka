<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One row per country (11 §4). Listings, locations, categories, plans and orders carry a market_id,
 * so a second country is a new row, not a migration (10 §16). Sri Lanka is inserted here because
 * the application cannot run without it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('markets', function (Blueprint $table): void {
            $table->id();
            $table->char('code', 2)->unique();
            $table->string('name_en', 64);
            $table->string('name_si', 64);
            $table->string('name_ta', 64);
            $table->char('currency', 3);
            $table->string('timezone', 64);
            $table->string('default_locale', 2);
            $table->json('locales');
            $table->string('status', 16)->default('active');
            $table->timestamps();
        });

        DB::table('markets')->insert([
            'code' => 'lk',
            'name_en' => 'Sri Lanka',
            'name_si' => 'ශ්‍රී ලංකාව',
            'name_ta' => 'இலங்கை',
            'currency' => 'LKR',
            'timezone' => 'Asia/Colombo',
            'default_locale' => 'en',
            'locales' => json_encode(['en', 'si', 'ta']),
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('markets');
    }
};
