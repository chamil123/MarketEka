<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Business plans (K-6-09): a plan is an order item of a plan product, for the order's business,
 * running from `starts_at` to `ends_at` (prepaid periods follow each other). `reminded_days`
 * keeps which reminder before its end the business has had (14, then 3), so each is sent once.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('order_items', function (Blueprint $table): void {
            $table->unsignedSmallInteger('reminded_days')->nullable()->after('ends_at');
            $table->index('ends_at');
        });
        Schema::table('orders', function (Blueprint $table): void {
            $table->index(['business_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->dropIndex(['business_id', 'status']);
        });
        Schema::table('order_items', function (Blueprint $table): void {
            $table->dropIndex(['ends_at']);
            $table->dropColumn('reminded_days');
        });
    }
};
