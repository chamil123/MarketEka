<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The category icon set (data/catalogue `src/icons.py`, out/icons.json): the drawings categories
 * can show on the website, each with its name in three languages for the back office's picker.
 * `shapes` is the drawing as a list of flat shapes ([{el, d, fill, ...}], a 48x48 view box),
 * checked when imported; the website and the back office draw the shapes one by one, never as
 * markup. A category names its icon by key (`categories.icon`); staff choose it, never draw it.
 *
 * Loaded by `catalogue:import` and `catalogue:icons`; an icon that leaves the pack is retired, not
 * deleted. A category still naming a retired icon shows the price tag until staff choose another.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('category_icons', function (Blueprint $table): void {
            $table->id();
            $table->string('key', 32)->unique();
            $table->string('label_en', 64);
            $table->string('label_si', 64);
            $table->string('label_ta', 64);
            $table->string('view_box', 32);
            $table->json('shapes');
            $table->unsignedSmallInteger('position')->default(0);
            $table->string('status', 8)->default('active');
            $table->timestamps();
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE category_icons ADD CONSTRAINT category_icons_status_check CHECK (status IN ('active','retired'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('category_icons');
    }
};
