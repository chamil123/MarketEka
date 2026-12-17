<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Each AI run with its subject and what a person did with it (11 §12 `ai_results`; 10 §9 rule 6).
 * The first task is `draft`: details suggested from a draft's photos (D29); the subject is the
 * draft's public id (a draft is Listings' and is known to other modules by it). The output holds
 * option values and scores only, never the photos or the seller's text. Kept 12 months.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_results', function (Blueprint $table): void {
            $table->id();
            $table->string('subject_type', 16);
            $table->string('subject_id', 32);
            $table->string('task', 24);
            $table->string('model', 64);
            $table->unsignedInteger('input_tokens')->default(0);
            $table->unsignedInteger('output_tokens')->default(0);
            $table->unsignedBigInteger('cost_micro_usd')->default(0);
            $table->json('output');
            $table->decimal('confidence', 5, 4)->nullable();
            $table->string('human_outcome', 12)->nullable();
            $table->timestamp('created_at');

            $table->index(['subject_type', 'subject_id']);
            $table->index(['task', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_results');
    }
};
