<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The published posting rules (K-2-18, 11 §4 `rule_codes`, BR7): every return or removal of an
 * ad names one. Loaded from data/policy (K-0-14) by `catalogue:import`; a rule that leaves the
 * pack is retired, never deleted, because old decisions name it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rule_codes', function (Blueprint $table): void {
            $table->id();
            // A letter for the group and two digits: P01, C04.
            $table->char('code', 3)->unique();
            $table->char('group', 1);
            $table->string('group_en', 80);
            $table->string('group_si', 80);
            $table->string('group_ta', 80);
            // What the rule leads to: remove the ad, return it to fix, or act on the account.
            $table->string('decision', 8);
            $table->string('severity', 8);
            // What sellers read, in their language: the title, why, and how to fix it.
            $table->string('title_en', 160);
            $table->string('title_si', 160);
            $table->string('title_ta', 160);
            $table->text('explanation_en');
            $table->text('explanation_si');
            $table->text('explanation_ta');
            $table->text('fix_hint_en')->nullable();
            $table->text('fix_hint_si')->nullable();
            $table->text('fix_hint_ta')->nullable();
            // Category keys the rule is about; empty: every category.
            $table->json('applies_to');
            // How breaches are usually found: keyword, risk, report, manual.
            $table->string('detect', 16);
            // For staff: the law or policy behind the rule.
            $table->text('basis')->nullable();
            $table->unsignedSmallInteger('position')->default(0);
            $table->string('status', 8)->default('active');
            $table->timestamps();

            $table->index(['status', 'position']);
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE rule_codes ADD CONSTRAINT rule_codes_decision_check CHECK (decision IN ('remove','return','account'))");
            DB::statement("ALTER TABLE rule_codes ADD CONSTRAINT rule_codes_severity_check CHECK (severity IN ('minor','major','severe'))");
            DB::statement("ALTER TABLE rule_codes ADD CONSTRAINT rule_codes_status_check CHECK (status IN ('active','retired'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('rule_codes');
    }
};
