<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Chat on a weak signal (K-4-02, MSG-01).
 *
 *   - `delivered_at`: when the message first reached the other side's app (their inbox or the
 *     conversation), for the "Delivered" mark. Reading it delivers it too.
 *   - `client_key`: the sending device's own key for the message. A device that sends again after
 *     losing the connection sends the same key, and the message is stored once. Unique per
 *     conversation and sender; null for a client that sends none.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('messages', function (Blueprint $table): void {
            $table->timestamp('delivered_at')->nullable()->after('created_at');
            $table->string('client_key', 64)->nullable()->after('sender_id');

            $table->unique(['conversation_id', 'sender_id', 'client_key']);
        });
    }

    public function down(): void
    {
        Schema::table('messages', function (Blueprint $table): void {
            $table->dropUnique(['conversation_id', 'sender_id', 'client_key']);
            $table->dropColumn(['delivered_at', 'client_key']);
        });
    }
};
