<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The search synonym dictionary (K-3-04, 11 §4 `search_synonyms`): a group of words a buyer may
 * type for the same thing, in any script. `term` names the group and is unique in its market;
 * search treats the term and every equivalent as one another. `scope` only sorts the list for
 * staff (category, general, brand, model, place). First loaded from data/catalogue by
 * `catalogue:import`, then kept by staff in the back office. Nothing is deleted: a group is retired.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('search_synonyms', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('market_id');
            $term = $table->string('term', 96);
            // Compared byte for byte: MySQL's default collation ignores some Sinhala and Tamil marks.
            if (DB::getDriverName() === 'mysql') {
                $term->collation('utf8mb4_bin');
            }
            $table->json('equivalents');
            $table->string('scope', 16);
            $table->string('status', 8)->default('active');
            $table->timestamps();

            $table->unique(['market_id', 'term']);
            $table->index(['market_id', 'status']);
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE search_synonyms ADD CONSTRAINT search_synonyms_scope_check CHECK (scope IN ('category','general','brand','model','place'))");
            DB::statement("ALTER TABLE search_synonyms ADD CONSTRAINT search_synonyms_status_check CHECK (status IN ('active','retired'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('search_synonyms');
    }
};
