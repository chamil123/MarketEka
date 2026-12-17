<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Paying a plan by bank transfer (K-6-13, PAY-03): how the member chose to pay an order, and the
 * short reference they write on the transfer, so staff find the order from the bank statement.
 * `pay_by` is null for the gateway's page (every order before this) and for orders that cost
 * nothing.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->string('pay_by', 16)->nullable()->after('idempotency_key');
            $table->string('pay_reference', 16)->nullable()->unique()->after('pay_by');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->dropUnique(['pay_reference']);
            $table->dropColumn(['pay_by', 'pay_reference']);
        });
    }
};
