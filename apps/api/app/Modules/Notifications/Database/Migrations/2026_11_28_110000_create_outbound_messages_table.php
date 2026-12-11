<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Every SMS, WhatsApp message and email sent, with its status and cost (11 §11). The destination
 * is kept only as a keyed hash; bodies are never stored, one-time codes never (11 §11).
 * Retention: 12 months.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('outbound_messages', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->string('channel', 16);
            $table->string('template', 64);
            $table->string('class', 16);
            $table->string('destination_hash', 64);
            $table->string('status', 16);
            $table->string('provider', 32);
            $table->string('provider_ref', 128)->nullable();
            $table->string('failure', 64)->nullable();
            $table->unsignedInteger('cost_minor')->default(0);
            $table->timestamp('created_at')->nullable();

            $table->index(['destination_hash', 'created_at']);
            $table->index(['channel', 'status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('outbound_messages');
    }
};
