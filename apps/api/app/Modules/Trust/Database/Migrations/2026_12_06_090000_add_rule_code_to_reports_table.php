<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The rule a moderator found broken when they acted on a report (K-4-08), for "removals per
 * code" (data/policy MODERATION.md §7) and the member's record. Null while open, and when no rule
 * was broken.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reports', function (Blueprint $table): void {
            $table->string('rule_code', 8)->nullable()->after('handled_at');
            // The queue reads the open reports of one thing together.
            $table->index(['target_type', 'target_id', 'subject_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::table('reports', function (Blueprint $table): void {
            $table->dropIndex(['target_type', 'target_id', 'subject_id', 'status']);
            $table->dropColumn('rule_code');
        });
    }
};
