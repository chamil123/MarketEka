<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What a photo can say, and what follows from an option (D29, AI-PHOTO-SUGGESTIONS.md §6), as
 * catalogue data like everything else on a form:
 *
 * - `attributes.vision_prompt`: the English sentence the photo reader matches each option against
 *   ("a photo of a {} car"); a field without one is never suggested from photos.
 * - `attribute_options.implies`: values that follow from the option ({"fuel": "hybrid"} on
 *   Toyota Aqua), suggested with it, never over a value the seller gave.
 *
 * Both come from data/catalogue (src/fields.py, src/defaults.py), loaded by `catalogue:import` and,
 * on their own, by `catalogue:vision` (safe after staff edits: the back office does not edit them).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attributes', function (Blueprint $table): void {
            $table->string('vision_prompt', 120)->nullable()->after('is_fixed');
        });

        Schema::table('attribute_options', function (Blueprint $table): void {
            $table->json('implies')->nullable()->after('aliases');
        });
    }

    public function down(): void
    {
        Schema::table('attribute_options', function (Blueprint $table): void {
            $table->dropColumn('implies');
        });

        Schema::table('attributes', function (Blueprint $table): void {
            $table->dropColumn('vision_prompt');
        });
    }
};
