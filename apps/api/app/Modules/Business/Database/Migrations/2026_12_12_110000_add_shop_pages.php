<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Shop pages (K-5-03, BIZ-02, BIZ-10): what a verified business says about itself, its logo, its
 * opening hours, its branches and the number it takes WhatsApp chats on.
 *
 * - `about` is stored as written, with the script it is written in (`about_script`).
 * - `logo_key`: the clean logo on the media disk (re-encoded without metadata); the thumbnail
 *   beside it ends in "-thumb". The upload waits under `incoming/` until the worker has it.
 * - `hours`: for each day (mon to sun) its opening and closing time ("08:30", "17:30"), or null
 *   when closed; null altogether when not given.
 * - `whatsapp_phone_id`: one of the owner's verified numbers (Identity's phone id): when it stops
 *   being verified, the shop shows no WhatsApp button.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('businesses', function (Blueprint $table): void {
            $table->text('about')->nullable()->after('city_id');
            $table->string('about_script', 8)->nullable()->after('about');
            $table->string('logo_key', 160)->nullable()->after('about_script');
            $table->json('hours')->nullable()->after('logo_key');
            $table->unsignedBigInteger('whatsapp_phone_id')->nullable()->after('hours');
        });

        Schema::create('business_branches', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->string('name', 80);
            $table->unsignedBigInteger('city_id');
            $table->string('address', 200);
            $table->unsignedTinyInteger('position')->default(0);
            $table->timestamps();
            $table->index(['business_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('business_branches');
        Schema::table('businesses', function (Blueprint $table): void {
            $table->dropColumn(['about', 'about_script', 'logo_key', 'hours', 'whatsapp_phone_id']);
        });
    }
};
