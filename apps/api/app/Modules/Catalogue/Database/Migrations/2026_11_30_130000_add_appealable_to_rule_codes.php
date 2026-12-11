<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Whether a seller may appeal a decision under a rule (K-2-19, data/policy APPEALS): every rule but
 * L01 (the legal request procedure applies) and A02 (the account closes). From the policy pack.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rule_codes', function (Blueprint $table): void {
            $table->boolean('appealable')->default(true)->after('detect');
        });
    }

    public function down(): void
    {
        Schema::table('rule_codes', function (Blueprint $table): void {
            $table->dropColumn('appealable');
        });
    }
};
