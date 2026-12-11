<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A report on a conversation may point at one message the other side wrote (K-4-08: "a single
 * message"). Its public id only: the message stays Messaging's, and the moderator reads it in the
 * conversation.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reports', function (Blueprint $table): void {
            $table->char('message_ref', 26)->nullable()->after('target_id');
        });
    }

    public function down(): void
    {
        Schema::table('reports', function (Blueprint $table): void {
            $table->dropColumn('message_ref');
        });
    }
};
