<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Moderation after the queue (K-2-19, 11 §8):
 *
 *   moderation_decisions  every review decision, by staff or by the risk rules. Append-only.
 *   appeals               one per decision, decided by a different staff member.
 *   decision_checks       second looks: severe removals, and a sample of approvals by the rules.
 *
 * Ads, members and staff are plain numbers, with no foreign key across modules (10 §5.2).
 * Kept 3 years (11 §8).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('moderation_decisions', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('listing_id');
            $table->unsignedBigInteger('seller_id');
            // The queue the ad waited in (K-2-17); null when it was not waiting (a live ad removed).
            $table->string('queue', 12)->nullable();
            $table->string('decision', 8);
            $table->char('rule_code', 3)->nullable();
            $table->string('note_to_seller', 500)->nullable();
            // For staff only; never shown to the seller.
            $table->text('internal_note')->nullable();
            // Null: decided by the risk rules.
            $table->unsignedBigInteger('staff_id')->nullable();
            // What the risk rules had found when the decision was made: [{rule, rule_code}].
            $table->json('risk_signals');
            $table->unsignedInteger('seconds_in_queue')->nullable();
            $table->timestamp('created_at');

            $table->index(['listing_id', 'created_at']);
            $table->index(['staff_id', 'created_at']);
            $table->index('rule_code');
        });

        Schema::create('appeals', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('decision_id')->unique();
            $table->unsignedBigInteger('listing_id');
            $table->unsignedBigInteger('user_id');
            // Who made the decision: they may not decide the appeal.
            $table->unsignedBigInteger('original_staff_id');
            $table->text('text');
            $table->string('status', 10)->default('open');
            $table->unsignedBigInteger('reviewed_by')->nullable();
            // What the seller reads: why the decision stands, or that it was changed.
            $table->string('outcome_note', 500)->nullable();
            $table->timestamp('created_at');
            $table->timestamp('decided_at')->nullable();

            $table->index(['status', 'created_at']);
            $table->index('listing_id');
        });

        Schema::create('decision_checks', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('decision_id')->unique();
            $table->unsignedBigInteger('listing_id');
            $table->string('kind', 16);
            // Who made the decision (null: the risk rules); they may not check it.
            $table->unsignedBigInteger('original_staff_id')->nullable();
            $table->string('status', 10)->default('open');
            $table->unsignedBigInteger('checked_by')->nullable();
            $table->string('note', 500)->nullable();
            $table->timestamp('created_at');
            $table->timestamp('checked_at')->nullable();

            $table->index(['status', 'kind', 'created_at']);
            $table->index('listing_id');
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE moderation_decisions ADD CONSTRAINT moderation_decisions_decision_check CHECK (decision IN ('approve','return','remove'))");
            DB::statement("ALTER TABLE appeals ADD CONSTRAINT appeals_status_check CHECK (status IN ('open','upheld','overturned','withdrawn'))");
            // 11 §8: the person who decides an appeal is never the one who made the decision.
            DB::statement('ALTER TABLE appeals ADD CONSTRAINT appeals_reviewer_check CHECK (reviewed_by IS NULL OR reviewed_by <> original_staff_id)');
            DB::statement("ALTER TABLE decision_checks ADD CONSTRAINT decision_checks_kind_check CHECK (kind IN ('second_review','sample'))");
            DB::statement("ALTER TABLE decision_checks ADD CONSTRAINT decision_checks_status_check CHECK (status IN ('open','confirmed','reversed','closed'))");
            DB::statement('ALTER TABLE decision_checks ADD CONSTRAINT decision_checks_checker_check CHECK (checked_by IS NULL OR original_staff_id IS NULL OR checked_by <> original_staff_id)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('decision_checks');
        Schema::dropIfExists('appeals');
        Schema::dropIfExists('moderation_decisions');
    }
};
