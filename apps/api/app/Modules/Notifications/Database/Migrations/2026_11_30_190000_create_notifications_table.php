<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The notification centre (K-2-22, NTF-01, 11 §11): what happened, for each member. The text is
 * not stored: `type` and `data` (an ad's id and title, a rule code, a date) are written out in the
 * reader's language when read. The member is a plain number, with no foreign key across modules.
 * Kept 6 months (11 §11).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notifications', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->unsignedBigInteger('user_id');
            $table->string('type', 32);
            $table->json('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamp('created_at');

            $table->index(['user_id', 'read_at', 'created_at']);
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');
    }
};
