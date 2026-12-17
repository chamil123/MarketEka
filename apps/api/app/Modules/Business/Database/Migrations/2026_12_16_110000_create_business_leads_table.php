<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The lead inbox (K-5-04, BIZ-05; 09 §5.10): one lead per business, ad and buyer, whichever ways
 * the buyer got in touch: a chat, a number shown, WhatsApp opened (each with its first and last
 * time). Only signed-in buyers make leads: a guest's reveal has no one to answer.
 *
 * - `seller_id`: the team member whose ad it is; `buyer_id` the buyer. Plain numbers, no foreign key
 *   across modules. `conversation_ref`: the conversation's public id once the buyer writes.
 * - `status` new, contacted (the business answered, or someone marked it) or closed;
 *   `assigned_member_id` the team member it is given to, or null.
 * - `waiting_since`: when the buyer's oldest message still without an answer came (null when
 *   nothing waits); `answered_at` the business's first answer; `alerted_at` when the team was last
 *   told that it waits (once per wait).
 * - `last_activity_at`: the latest contact or answer, for the list's order and for retention:
 *   deleted 12 months after it (config/retention.php `leads`) [A].
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('business_leads', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->unsignedBigInteger('listing_id');
            $table->unsignedBigInteger('seller_id');
            $table->unsignedBigInteger('buyer_id');
            $table->ulid('conversation_ref')->nullable();
            $table->timestamp('chat_first_at')->nullable();
            $table->timestamp('chat_last_at')->nullable();
            $table->timestamp('phone_first_at')->nullable();
            $table->timestamp('phone_last_at')->nullable();
            $table->timestamp('whatsapp_first_at')->nullable();
            $table->timestamp('whatsapp_last_at')->nullable();
            // new, contacted, closed
            $table->string('status', 12)->default('new');
            $table->unsignedBigInteger('assigned_member_id')->nullable();
            $table->timestamp('waiting_since')->nullable();
            $table->timestamp('answered_at')->nullable();
            $table->timestamp('alerted_at')->nullable();
            $table->timestamp('last_activity_at');
            $table->timestamps();

            $table->unique(['business_id', 'listing_id', 'buyer_id']);
            $table->index(['business_id', 'status', 'last_activity_at']);
            $table->index(['business_id', 'assigned_member_id']);
            $table->index(['business_id', 'seller_id']);
            $table->index('buyer_id');
            $table->index('conversation_ref');
            $table->index('waiting_since');
            $table->index('last_activity_at');
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE business_leads ADD CONSTRAINT business_leads_status_check CHECK (status IN ('new','contacted','closed'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('business_leads');
    }
};
