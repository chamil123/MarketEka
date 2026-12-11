<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Promo codes and free credits (K-6-10, PAY-11; 11 §10). Kept 7 years with the orders they
 * discount [A].
 *
 * - `promo_codes`: a code staff publish, a percentage or a fixed amount off, for some products or
 *   all, between two dates, for a number of uses in all and per member. A code is never edited:
 *   staff stop it and publish another, so the terms a member saw are the terms they got. An order
 *   that used one keeps it in `orders.promo_code_id`; a use is an order paid or still waiting to be.
 * - `credit_grants`: free boosts given to a member, each a number of one product until a date
 *   (the launch credits, or staff's goodwill). Not bought, not transferable, never money (BR14);
 *   the paid credits wallet is R3 (PAY-05, Q25). `key` makes a grant once only ("launch:{member}").
 * - `credit_transactions`: append-only: each grant, each credit spent on an order, each one given
 *   back (an order refunded). `used` on the grant is their running total, kept under a lock.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('promo_codes', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('market_id');
            $table->string('code', 24);
            $table->unsignedTinyInteger('percent_off')->nullable();
            $table->unsignedBigInteger('amount_off_minor')->nullable();
            $table->json('products')->nullable();
            $table->timestamp('starts_at');
            $table->timestamp('ends_at')->nullable();
            $table->unsignedInteger('max_uses')->nullable();
            $table->unsignedSmallInteger('per_member')->default(1);
            $table->string('note', 200);
            $table->unsignedBigInteger('created_by');
            $table->timestamp('stopped_at')->nullable();
            $table->unsignedBigInteger('stopped_by')->nullable();
            $table->timestamps();
            $table->unique(['market_id', 'code']);
        });

        Schema::table('orders', function (Blueprint $table): void {
            $table->index(['promo_code_id', 'status']);
        });

        Schema::create('credit_grants', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->unsignedBigInteger('user_id');
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->unsignedSmallInteger('units');
            $table->unsignedSmallInteger('used')->default(0);
            $table->string('source', 12);
            $table->string('key', 80)->nullable()->unique();
            $table->unsignedBigInteger('granted_by')->nullable();
            $table->text('reason')->nullable();
            $table->timestamp('expires_at');
            $table->timestamps();
            $table->index(['user_id', 'expires_at']);
            $table->index(['source', 'created_at']);
        });

        Schema::create('credit_transactions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('credit_grant_id')->constrained('credit_grants')->restrictOnDelete();
            $table->unsignedBigInteger('order_id')->nullable();
            $table->string('kind', 12);
            $table->smallInteger('units');
            $table->timestamp('created_at')->nullable();
            $table->index('order_id');
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE promo_codes ADD CONSTRAINT promo_codes_discount_check CHECK ((percent_off IS NULL) <> (amount_off_minor IS NULL))');
            DB::statement('ALTER TABLE promo_codes ADD CONSTRAINT promo_codes_percent_check CHECK (percent_off IS NULL OR percent_off BETWEEN 1 AND 100)');
            DB::statement('ALTER TABLE credit_grants ADD CONSTRAINT credit_grants_used_check CHECK (used <= units)');
            DB::statement("ALTER TABLE credit_grants ADD CONSTRAINT credit_grants_source_check CHECK (source IN ('launch','staff'))");
            DB::statement("ALTER TABLE credit_transactions ADD CONSTRAINT credit_transactions_kind_check CHECK (kind IN ('grant','spend','return'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('credit_transactions');
        Schema::dropIfExists('credit_grants');
        Schema::table('orders', function (Blueprint $table): void {
            $table->dropIndex(['promo_code_id', 'status']);
        });
        Schema::dropIfExists('promo_codes');
    }
};
