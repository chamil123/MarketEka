<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Web push subscriptions (K-4-13, NTF-02; 11 §11): one per signed-in device that turned alerts on.
 *
 *   - `device_id` is the sign-in's public id (Identity's member sessions): a device gets alerts only
 *     while it is signed in, and one device has one subscription;
 *   - `endpoint` is the browser's address at its push service, kept once (`endpoint_hash`);
 *   - `p256dh` and `auth` are the browser's keys that each message is encrypted with, stored encrypted;
 *   - removed when the push service says it is gone, after repeated failures, or once the device
 *     is signed out.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('push_subscriptions', function (Blueprint $table): void {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->unsignedBigInteger('user_id')->index();
            $table->char('device_id', 26)->unique();
            $table->text('endpoint');
            $table->char('endpoint_hash', 64)->unique();
            $table->text('p256dh');
            $table->text('auth');
            $table->string('device_label', 64)->default('');
            $table->timestamp('last_ok_at')->nullable();
            $table->unsignedSmallInteger('failed_count')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('push_subscriptions');
    }
};
