<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A boost delivered as sold, or given back (K-6-08), and refunds of part of a payment (K-6-11):
 *
 * - listing_promotions: a boost waits (`waiting`) while its ad is off the site, with the minutes it
 *   still has, and is refunded (`refunded`) when it cannot run; `extended_minutes` counts the time
 *   added after an outage.
 * - billing_outages: the times the site or its search did not work, as staff recorded them; the
 *   boosts running then get the time back.
 * - refunds: `cause` (staff, or not_delivered by the fair-delivery rule, with no staff member).
 * - invoices: `refund_id`, so each refund has its own credit note and a payment can be refunded in parts.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('listing_promotions', function (Blueprint $table): void {
            $table->timestamp('waiting_since')->nullable()->after('status');
            $table->unsignedInteger('remaining_minutes')->nullable()->after('waiting_since');
            $table->unsignedInteger('extended_minutes')->default(0)->after('remaining_minutes');
            $table->index(['status', 'waiting_since']);
        });

        Schema::create('billing_outages', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->string('what', 12);
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->text('reason');
            $table->unsignedBigInteger('recorded_by');
            $table->unsignedInteger('boosts_extended')->default(0);
            $table->unsignedInteger('bumps_repeated')->default(0);
            $table->timestamp('created_at')->nullable();
            $table->index('starts_at');
        });

        Schema::table('refunds', function (Blueprint $table): void {
            $table->string('cause', 16)->default('staff')->after('status');
            $table->unsignedBigInteger('requested_by')->nullable()->change();
            $table->unsignedBigInteger('order_item_id')->nullable()->after('order_id');
        });

        Schema::table('invoices', function (Blueprint $table): void {
            $table->unsignedBigInteger('refund_id')->nullable()->after('corrects_id');
            $table->unique('refund_id');
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE listing_promotions DROP CHECK listing_promotions_status_check');
            DB::statement("ALTER TABLE listing_promotions ADD CONSTRAINT listing_promotions_status_check CHECK (status IN ('scheduled','active','waiting','ended','cancelled','refunded'))");
            DB::statement("ALTER TABLE billing_outages ADD CONSTRAINT billing_outages_what_check CHECK (what IN ('site','search') AND ends_at > starts_at)");
            DB::statement("ALTER TABLE refunds ADD CONSTRAINT refunds_cause_check CHECK (cause IN ('staff','not_delivered') AND (cause = 'not_delivered' OR requested_by IS NOT NULL))");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE refunds DROP CHECK refunds_cause_check');
            DB::statement('ALTER TABLE listing_promotions DROP CHECK listing_promotions_status_check');
            DB::statement("ALTER TABLE listing_promotions ADD CONSTRAINT listing_promotions_status_check CHECK (status IN ('scheduled','active','ended','cancelled'))");
        }
        Schema::table('invoices', function (Blueprint $table): void {
            $table->dropUnique(['refund_id']);
            $table->dropColumn('refund_id');
        });
        Schema::table('refunds', function (Blueprint $table): void {
            $table->dropColumn(['cause', 'order_item_id']);
        });
        Schema::dropIfExists('billing_outages');
        Schema::table('listing_promotions', function (Blueprint $table): void {
            $table->dropIndex(['status', 'waiting_since']);
            $table->dropColumn(['waiting_since', 'remaining_minutes', 'extended_minutes']);
        });
    }
};
