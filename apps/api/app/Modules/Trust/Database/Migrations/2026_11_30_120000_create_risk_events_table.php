<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Each time a risk rule fired (K-2-17, 11 §8 `risk_events`): on what (an ad now; messages later),
 * which rule, the published rule it hints at, its weight and what was found. The rules themselves
 * are configuration (config/risk.php), so `rule` names one instead of pointing at a `risk_rules`
 * row. Kept 12 months, for the console and to measure how many held ads were fine
 * (MODERATION.md §7). The subject is a plain number, with no foreign key across modules.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('risk_events', function (Blueprint $table): void {
            $table->id();
            $table->string('subject_type', 16);
            $table->unsignedBigInteger('subject_id');
            $table->string('rule', 24);
            $table->char('rule_code', 3)->nullable();
            $table->unsignedSmallInteger('score');
            $table->json('context');
            $table->timestamp('created_at');

            $table->index(['subject_type', 'subject_id', 'created_at']);
            $table->index(['rule', 'created_at']);
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('risk_events');
    }
};
