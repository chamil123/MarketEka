<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Requests for a copy of one's data and for closing one's account, with their due dates
 * (11 §13 `data_requests`, K-4-18). Owned by the shared kernel: every module adds its part
 * through App\Shared\Privacy\PersonalData.
 *
 * `user_id` is the member (Identity's users) and `staff_id` the staff member who entered a request
 * received outside the website (by email or letter), both plain numbers across modules.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('data_requests', function (Blueprint $table): void {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->unsignedBigInteger('user_id')->index();
            $table->string('type', 16);
            $table->string('status', 16);
            // The language of the member's copy and its notes.
            $table->string('locale', 2);
            // member: from their account; staff: entered by staff, with how it came in (`note`).
            $table->string('source', 16);
            $table->unsignedBigInteger('staff_id')->nullable();
            $table->string('note', 500)->nullable();
            $table->timestamp('due_at');
            $table->timestamp('completed_at')->nullable();
            // The copy, on the private disk (config privacy.export), until `file_expires_at`.
            $table->string('file_key')->nullable();
            $table->unsignedBigInteger('file_bytes')->nullable();
            $table->timestamp('file_expires_at')->nullable();
            $table->timestamp('downloaded_at')->nullable();
            // A deletion: what was erased, per module (counts only).
            $table->json('summary')->nullable();
            $table->timestamps();

            $table->index(['status', 'due_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('data_requests');
    }
};
