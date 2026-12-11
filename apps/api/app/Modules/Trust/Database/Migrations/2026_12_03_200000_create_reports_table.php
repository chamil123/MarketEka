<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Members' reports (TRS-01, 11 §8): what is reported (`target_type`, `target_id`), who it is about
 * (`subject_id`: the member whose conduct a moderator judges), why (`reason`, one of Trust's
 * ReportReason, and the reporter's own words), and what staff did. Reports on a conversation come
 * first (K-4-07); ads and members follow with the queue (K-4-08).
 *
 * Members, conversations and ads are plain numbers, with no foreign key across modules. Kept 3
 * years, as evidence of repeat offending and for authorities (11 §8).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reports', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->unsignedBigInteger('reporter_id');
            // conversation (K-4-07); ad, member or message (K-4-08)
            $table->string('target_type', 16);
            $table->unsignedBigInteger('target_id');
            $table->unsignedBigInteger('subject_id');
            $table->string('reason', 32);
            // The reporter's own words, stored as written.
            $table->text('details')->nullable();
            $table->string('details_script', 8)->nullable();
            // open, actioned, dismissed
            $table->string('status', 12)->default('open');
            $table->unsignedBigInteger('handled_by')->nullable();
            $table->timestamp('handled_at')->nullable();
            $table->text('outcome_note')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
            $table->index(['target_type', 'target_id']);
            $table->index(['subject_id', 'created_at']);
            $table->index(['reporter_id', 'created_at']);
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE reports ADD CONSTRAINT reports_target_type_check CHECK (target_type IN ('conversation','ad','member','message'))");
            DB::statement("ALTER TABLE reports ADD CONSTRAINT reports_status_check CHECK (status IN ('open','actioned','dismissed'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('reports');
    }
};
