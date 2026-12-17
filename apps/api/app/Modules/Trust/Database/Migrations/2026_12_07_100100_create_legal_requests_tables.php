<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Requests from the police, a court or another authority (K-4-20, TRS-12; 11 §8 `legal_requests`,
 * MODERATION.md §6): who asked, under which reference, how and when it came, what it asks
 * (`scope`, as written), by when it must be acted on, and how it was answered.
 *
 * - `kind`: disclosure (data about a member), takedown (an ad comes off the site, under L01) or
 *   preservation (keep records).
 * - `hold_until`: while it is in the future, nothing the request names is deleted by the retention
 *   job, whatever its period (11 §16 point 5). Every request holds what it names from the start.
 * - `legal_request_targets`: what the request names (a member, an ad, a conversation), by plain
 *   number with the reference as entered, and what was done to each: the takedown log
 *   (`acted_at`, `acted_by`) and the copy prepared for the authority (`data_request_id`).
 *
 * Members, ads, conversations, staff and data requests are plain numbers, with no foreign key
 * across modules. Kept 7 years after the request was answered or refused [A: to confirm with a
 * lawyer], and never while a hold lasts.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('legal_requests', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            // disclosure, takedown, preservation
            $table->string('kind', 16);
            // Who asked (a police station, a court, a regulator) and their reference, as written.
            $table->string('authority', 200);
            $table->string('reference', 100);
            // email, letter, in_person
            $table->string('received_via', 16);
            $table->timestamp('received_at');
            // What is asked, as written in the request.
            $table->text('scope');
            // open, answered, refused
            $table->string('status', 12)->default('open');
            $table->timestamp('due_at');
            $table->timestamp('hold_until')->nullable();
            // Who entered it, and who answered or refused it, with what was given or why not.
            $table->unsignedBigInteger('staff_id');
            $table->unsignedBigInteger('handled_by')->nullable();
            $table->timestamp('handled_at')->nullable();
            $table->text('response_summary')->nullable();
            $table->timestamps();

            $table->index(['status', 'due_at']);
            $table->index('hold_until');
        });

        Schema::create('legal_request_targets', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_request_id')->constrained('legal_requests')->cascadeOnDelete();
            // member, ad, conversation
            $table->string('target_type', 16);
            $table->unsignedBigInteger('target_id');
            // The public reference staff entered, kept should the record itself go later.
            $table->string('reference', 26);
            // The takedown, or the copy asked for: when, and by whom.
            $table->timestamp('acted_at')->nullable();
            $table->unsignedBigInteger('acted_by')->nullable();
            // The copy of a member's data for the authority (Shared's data_requests).
            $table->unsignedBigInteger('data_request_id')->nullable();
            $table->timestamp('created_at');

            // Named: the generated name is 67 characters, over MySQL's limit of 64.
            $table->unique(['legal_request_id', 'target_type', 'target_id'], 'legal_request_targets_request_target_unique');
            $table->index(['target_type', 'target_id']);
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE legal_requests ADD CONSTRAINT legal_requests_kind_check CHECK (kind IN ('disclosure','takedown','preservation'))");
            DB::statement("ALTER TABLE legal_requests ADD CONSTRAINT legal_requests_status_check CHECK (status IN ('open','answered','refused'))");
            DB::statement("ALTER TABLE legal_requests ADD CONSTRAINT legal_requests_received_via_check CHECK (received_via IN ('email','letter','in_person'))");
            DB::statement("ALTER TABLE legal_request_targets ADD CONSTRAINT legal_request_targets_type_check CHECK (target_type IN ('member','ad','conversation'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('legal_request_targets');
        Schema::dropIfExists('legal_requests');
    }
};
