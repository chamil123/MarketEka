<?php

declare(strict_types=1);

use App\Shared\Audit\AuditPartitions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The append-only audit log (11 §13), owned by the shared kernel.
 *
 * On MySQL the table is partitioned by month from the start (11 §13), so that old months can be
 * archived and dropped without touching recent ones. MySQL requires the partitioning column in
 * every unique key, hence the primary key (id, created_at). `audit:partitions` (scheduled
 * monthly) keeps partitions ready ahead of time. Other databases (SQLite in tests) get the same
 * columns without partitions.
 *
 * Columns added to 11 §13: `reason` (sensitive actions need one, 12) and `request_id`
 * (to match an entry to the request's logs).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement(<<<'SQL'
                CREATE TABLE audit_logs (
                    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                    actor_type VARCHAR(16) NOT NULL,
                    actor_id BIGINT UNSIGNED NULL,
                    action VARCHAR(96) NOT NULL,
                    subject_type VARCHAR(64) NULL,
                    subject_id VARCHAR(64) NULL,
                    `before` JSON NULL,
                    `after` JSON NULL,
                    reason TEXT NULL,
                    ip VARCHAR(45) NULL,
                    user_agent VARCHAR(512) NULL,
                    request_id VARCHAR(64) NULL,
                    created_at DATETIME NOT NULL,
                    PRIMARY KEY (id, created_at),
                    KEY audit_logs_subject_index (subject_type, subject_id, created_at),
                    KEY audit_logs_actor_index (actor_type, actor_id, created_at),
                    KEY audit_logs_action_index (action),
                    CONSTRAINT audit_logs_actor_type_check CHECK (actor_type IN ('staff', 'user', 'guest', 'system'))
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
                SQL.' '.AuditPartitions::initialClause());

            return;
        }

        Schema::create('audit_logs', function (Blueprint $table): void {
            $table->id();
            $table->string('actor_type', 16);
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('action', 96)->index();
            $table->string('subject_type', 64)->nullable();
            $table->string('subject_id', 64)->nullable();
            $table->json('before')->nullable();
            $table->json('after')->nullable();
            $table->text('reason')->nullable();
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 512)->nullable();
            $table->string('request_id', 64)->nullable();
            $table->dateTime('created_at');
            $table->index(['subject_type', 'subject_id', 'created_at'], 'audit_logs_subject_index');
            $table->index(['actor_type', 'actor_id', 'created_at'], 'audit_logs_actor_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
    }
};
