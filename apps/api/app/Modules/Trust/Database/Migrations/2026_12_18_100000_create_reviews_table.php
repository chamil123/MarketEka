<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Reviews of sellers (K-5-09, TRS-06; 11 §8 `reviews`; BR12): one per member and ad, only after a
 * real contact about that ad (`evidence_kind` and `evidence_id`: the conversation or the reveal).
 * `status`: published, held (a fraud check stopped it for a person) or hidden (by staff, with a
 * rule code). Staff never change a review's words or its rating (BR6). The seller may answer once
 * (`seller_reply`), and change the answer. `reviewer_id` is null once the reviewer erased their
 * account: the review stays, without a name.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reviews', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->unsignedBigInteger('listing_id');
            $table->unsignedBigInteger('reviewer_id')->nullable();
            $table->unsignedBigInteger('seller_id');
            // The business whose team the seller was in when the review was written (K-5-01).
            $table->unsignedBigInteger('business_id')->nullable();
            $table->unsignedTinyInteger('rating');
            $table->json('tags')->nullable();
            $table->text('body')->nullable();
            $table->string('text_script', 8)->nullable();
            $table->string('status', 12);
            // Why a fraud check held it (a check's code), until a person decides.
            $table->string('hold_reason', 40)->nullable();
            // A staff decision: the rule code it names, who made it and when.
            $table->string('rule_code', 8)->nullable();
            $table->unsignedBigInteger('decided_by')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->unsignedInteger('report_count')->default(0);
            $table->timestamp('reported_at')->nullable();
            $table->text('seller_reply')->nullable();
            $table->string('reply_script', 8)->nullable();
            $table->timestamp('replied_at')->nullable();
            $table->string('evidence_kind', 8);
            $table->unsignedBigInteger('evidence_id');
            $table->timestamps();

            $table->unique(['listing_id', 'reviewer_id']);
            $table->index(['seller_id', 'status', 'created_at']);
            $table->index(['reviewer_id', 'created_at']);
            $table->index(['status', 'created_at']);
            $table->index('reported_at');
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE reviews ADD CONSTRAINT reviews_status_check CHECK (status IN ('published','held','hidden'))");
            DB::statement('ALTER TABLE reviews ADD CONSTRAINT reviews_rating_check CHECK (rating BETWEEN 1 AND 5)');
            DB::statement('ALTER TABLE reviews ADD CONSTRAINT reviews_self_check CHECK (reviewer_id IS NULL OR reviewer_id <> seller_id)');
            DB::statement("ALTER TABLE reviews ADD CONSTRAINT reviews_evidence_check CHECK (evidence_kind IN ('chat','reveal'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('reviews');
    }
};
