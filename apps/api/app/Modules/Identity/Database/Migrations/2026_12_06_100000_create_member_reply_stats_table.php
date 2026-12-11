<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * How each member answers the buyers who write to them (K-4-09, TRS-05): of the conversations
 * buyers started in the last 90 days (config/members.php `replies`), how many they answered and
 * how long they usually took (the median, in seconds). Computed every night by Messaging, which
 * replaces the whole table; a member with no such conversation has no row.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('member_reply_stats', function (Blueprint $table): void {
            $table->unsignedBigInteger('user_id')->primary();
            $table->unsignedInteger('conversations');
            $table->unsignedInteger('replied');
            // Null when none was answered.
            $table->unsignedInteger('typical_seconds')->nullable();
            $table->timestamp('computed_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('member_reply_stats');
    }
};
