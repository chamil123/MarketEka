<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Verifications (11 §3 `user_verifications`; K-5-01, BIZ-01): a business's papers and staff's
 * decision. `documents` lists the photos sent, each with its file and state; the files are deleted
 * 30 days after the decision (`verification_documents`, config/retention.php) and the row keeps
 * the outcome, the kind of paper and the last four characters of its number.
 *
 * `type` is "business" now; an identity check can follow (11 §3). The business is a plain number,
 * with no foreign key across modules.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_verifications', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('type', 16)->default('business');
            $table->unsignedBigInteger('business_id')->nullable();
            // The name the member gave, which staff check against the papers.
            $table->string('subject_name', 160);
            $table->string('document_type', 32);
            $table->string('document_last4', 4)->nullable();
            // [{key, state: processing|ready|failed}]
            $table->json('documents');
            $table->string('status', 12)->default('pending');
            $table->string('rejection_reason', 32)->nullable();
            // Staff's words to the member with a rejection or a withdrawal.
            $table->text('note')->nullable();
            $table->unsignedBigInteger('reviewed_by')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('documents_deleted_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
            $table->index(['user_id', 'type', 'id']);
            $table->index(['reviewed_at']);
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE user_verifications ADD CONSTRAINT user_verifications_status_check CHECK (status IN ('pending','approved','rejected','revoked','withdrawn'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('user_verifications');
    }
};
