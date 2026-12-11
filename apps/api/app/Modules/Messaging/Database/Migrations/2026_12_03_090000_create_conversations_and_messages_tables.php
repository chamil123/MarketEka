<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Chat (K-4-01, 11 §7, MSG-01): one conversation per ad and buyer, and its messages.
 *
 * References to other modules' rows (ad, buyer, seller) are plain indexed columns (10 §5). So is a
 * message's conversation: `messages` is to be partitioned by month once it is large (11 §15), and
 * a partitioned table cannot have foreign keys. Messages are the members' own words, stored as
 * written with the script they are in. Kept 24 months after a conversation's last message
 * (11 §7, the retention job of K-4-19).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('conversations', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->unsignedBigInteger('listing_id');
            $table->unsignedBigInteger('buyer_id');
            $table->unsignedBigInteger('seller_id');
            // R2: a business's team shares its inbox.
            $table->unsignedBigInteger('business_id')->nullable();
            $table->string('status', 8)->default('open');
            $table->timestamp('last_message_at')->nullable();
            $table->unsignedInteger('buyer_unread')->default(0);
            $table->unsignedInteger('seller_unread')->default(0);
            $table->timestamps();

            $table->unique(['listing_id', 'buyer_id']);
            $table->index(['seller_id', 'last_message_at']);
            $table->index(['buyer_id', 'last_message_at']);
        });

        Schema::create('messages', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->unsignedBigInteger('conversation_id');
            $table->unsignedBigInteger('sender_id');
            // text now; offer, image, system and warning come with later items (R2, K-4-05).
            $table->string('kind', 8)->default('text');
            $table->text('body');
            // The script the member wrote in (sinh, taml, latn, mixed), for the text's `lang`.
            $table->string('text_script', 8)->nullable();
            $table->json('meta')->nullable();
            $table->json('flags')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->timestamp('read_at')->nullable();

            $table->index(['conversation_id', 'id']);
        });

        if (in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            Schema::getConnection()->statement("ALTER TABLE conversations ADD CONSTRAINT conversations_status_check CHECK (status IN ('open','blocked','closed'))");
            Schema::getConnection()->statement("ALTER TABLE messages ADD CONSTRAINT messages_kind_check CHECK (kind IN ('text','offer','image','system','warning'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('messages');
        Schema::dropIfExists('conversations');
    }
};
