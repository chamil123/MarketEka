<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What a member chose about being told (K-4-14, NTF-06; 11 §11):
 *
 *   - notification_preferences: a kind of notice (ads, messages, alerts) on a channel (email, push),
 *     on or off. Only the member's choices are rows; without one, the channel is on;
 *   - notification_settings: one row a member, for quiet hours (alerts on devices without sound
 *     or vibration at night). Without one, quiet hours are on.
 *
 * Marketing is not here: it is consent, in Identity's ledger (BR10).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notification_preferences', function (Blueprint $table): void {
            $table->unsignedBigInteger('user_id');
            $table->string('type', 32);
            $table->string('channel', 16);
            $table->boolean('enabled');
            $table->timestamp('updated_at')->nullable();

            $table->primary(['user_id', 'type', 'channel']);
        });

        Schema::create('notification_settings', function (Blueprint $table): void {
            $table->unsignedBigInteger('user_id')->primary();
            $table->boolean('quiet_hours');
            $table->timestamp('updated_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_settings');
        Schema::dropIfExists('notification_preferences');
    }
};
