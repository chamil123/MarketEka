<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Paying through a gateway (K-6-03 to K-6-05, K-6-11; 11 §10):
 *
 * - invoices: one for each order money paid for, and a credit note for each refund of it. Numbers
 *   run without gaps per market, series and year (`invoice_numbers`, taken under a lock in the
 *   payment's own transaction, so a rolled-back payment takes no number). Never changed after issue.
 * - refunds: asked for by one staff member, approved by another (two people), then sent to the gateway.
 * - billing_reconciliations: each daily check against the gateway's records (K-6-04).
 */
return new class extends Migration
{
    public function up(): void
    {
        // One counter per market, series (invoice, credit_note) and year.
        Schema::create('invoice_numbers', function (Blueprint $table): void {
            $table->unsignedBigInteger('market_id');
            $table->string('series', 12);
            $table->unsignedSmallInteger('year');
            $table->unsignedInteger('last');
            $table->primary(['market_id', 'series', 'year']);
        });

        Schema::create('invoices', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('market_id');
            $table->foreignId('order_id')->constrained('orders')->restrictOnDelete();
            $table->unsignedBigInteger('payment_id')->nullable();
            // invoice, or credit_note (a refund's), which names the invoice it corrects.
            $table->string('kind', 12);
            $table->unsignedBigInteger('corrects_id')->nullable();
            $table->string('number', 24);
            $table->unsignedSmallInteger('year');
            $table->unsignedInteger('sequence');
            $table->timestamp('issued_at');
            $table->string('buyer_name', 160);
            $table->string('buyer_tax_no', 40)->nullable();
            $table->json('lines');
            $table->json('tax_lines');
            $table->unsignedBigInteger('subtotal_minor');
            $table->unsignedBigInteger('discount_minor');
            $table->unsignedBigInteger('tax_minor');
            $table->unsignedBigInteger('total_minor');
            $table->char('currency', 3);
            $table->string('pdf_key', 160)->nullable();
            $table->timestamp('created_at')->nullable();
            $table->unique(['market_id', 'kind', 'year', 'sequence']);
            $table->unique(['market_id', 'number']);
            $table->index('order_id');
        });

        Schema::create('refunds', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('payment_id')->constrained('payments')->restrictOnDelete();
            $table->foreignId('order_id')->constrained('orders')->restrictOnDelete();
            $table->unsignedBigInteger('amount_minor');
            $table->char('currency', 3);
            $table->text('reason');
            // requested, refunded, failed (the gateway refused; may be approved again), rejected
            $table->string('status', 12);
            $table->unsignedBigInteger('requested_by');
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->text('decision_reason')->nullable();
            $table->string('gateway_reference', 120)->nullable();
            $table->string('gateway_message', 250)->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'created_at']);
            $table->index('payment_id');
        });

        Schema::create('billing_reconciliations', function (Blueprint $table): void {
            $table->id();
            $table->string('gateway', 24);
            $table->timestamp('from');
            $table->timestamp('to');
            $table->unsignedInteger('orders_checked')->default(0);
            $table->unsignedInteger('recovered')->default(0);
            $table->unsignedInteger('fees')->default(0);
            $table->json('problems');
            $table->string('status', 12);
            $table->timestamp('started_at');
            $table->timestamp('finished_at')->nullable();
            $table->index('started_at');
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE invoices ADD CONSTRAINT invoices_kind_check CHECK (kind IN ('invoice','credit_note'))");
            DB::statement("ALTER TABLE refunds ADD CONSTRAINT refunds_status_check CHECK (status IN ('requested','refunded','failed','rejected'))");
            // Two people: the one who approves is never the one who asked.
            DB::statement('ALTER TABLE refunds ADD CONSTRAINT refunds_two_people_check CHECK (approved_by IS NULL OR approved_by <> requested_by)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('billing_reconciliations');
        Schema::dropIfExists('refunds');
        Schema::dropIfExists('invoices');
        Schema::dropIfExists('invoice_numbers');
    }
};
