<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * When the seller first answered the buyer who wrote to them (K-4-09, TRS-05): set by the seller's
 * first message, for how members answer buyers. Conversations from before are filled from their
 * messages.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('conversations', function (Blueprint $table): void {
            $table->timestamp('first_reply_at')->nullable()->after('last_message_at');
            // The nightly reply facts read the conversations started in a window.
            $table->index('created_at');
        });

        DB::statement('UPDATE conversations SET first_reply_at = (SELECT MIN(messages.created_at) FROM messages WHERE messages.conversation_id = conversations.id AND messages.sender_id = conversations.seller_id)');
    }

    public function down(): void
    {
        Schema::table('conversations', function (Blueprint $table): void {
            $table->dropIndex(['created_at']);
            $table->dropColumn('first_reply_at');
        });
    }
};
