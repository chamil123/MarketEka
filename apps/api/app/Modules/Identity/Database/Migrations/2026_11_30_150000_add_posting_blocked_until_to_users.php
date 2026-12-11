<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Until when a member may post no new ads (K-2-21, MODERATION.md §4: 3 strikes, 7 days; 5 strikes,
 * 30 days). Set by Trust's sanctions through MemberStanding; null: no block. Their account and
 * their live ads are not affected.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->timestamp('posting_blocked_until')->nullable()->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('posting_blocked_until');
        });
    }
};
