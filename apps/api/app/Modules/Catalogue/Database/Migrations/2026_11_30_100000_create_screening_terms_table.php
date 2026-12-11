<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Words that hold an ad for a person to read (K-2-17, data/policy `screening_terms`): each belongs
 * to the published rule it hints at (P01 weapons, F02 payment before viewing) and is written in
 * English, romanised Sinhala or Tamil (`latn`), Sinhala or Tamil. A term only holds an ad; it never
 * rejects one. Loaded by `catalogue:import`; a term that leaves the pack is retired, not deleted,
 * because the risk events that name it are kept.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('screening_terms', function (Blueprint $table): void {
            $table->id();
            $table->char('rule_code', 3);
            // en, latn (romanised), si, ta: how the term is matched.
            $table->string('lang', 4);
            $term = $table->string('term', 80);
            // Compared byte for byte: MySQL's default collation ignores some Sinhala and Tamil marks.
            if (DB::getDriverName() === 'mysql') {
                $term->collation('utf8mb4_bin');
            }
            $table->string('status', 8)->default('active');
            $table->timestamps();

            $table->unique(['rule_code', 'lang', 'term']);
            $table->index('status');
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE screening_terms ADD CONSTRAINT screening_terms_lang_check CHECK (lang IN ('en','latn','si','ta'))");
            DB::statement("ALTER TABLE screening_terms ADD CONSTRAINT screening_terms_status_check CHECK (status IN ('active','retired'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('screening_terms');
    }
};
