<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Billing (K-6-01, K-6-02; 11 §10): what is sold and at what price, orders, payments, the
 * append-only ledger, and the boosts running on ads. Billing records are kept 7 years [A].
 *
 * As built:
 * - `prices` has no `effective_to`: a price runs until the next row for the same product and
 *   category group starts, so periods cannot overlap and no row is ever changed (BR9). A row that
 *   has not started yet may be cancelled (deleted); no order can have used it.
 * - `orders` say how they were paid for when no gateway was involved: `offer` (a staff grant, a
 *   launch offer) with the discount that made them free.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plans', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('market_id');
            $table->string('code', 24);
            $table->json('features');
            $table->string('status', 12)->default('active');
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
            $table->unique(['market_id', 'code']);
        });

        Schema::create('products', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('market_id');
            $table->string('code', 32);
            $table->string('kind', 12);
            $table->string('placement', 12)->nullable();
            $table->foreignId('plan_id')->nullable()->constrained('plans')->restrictOnDelete();
            $table->unsignedSmallInteger('duration_days')->nullable();
            $table->string('status', 12)->default('active');
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
            $table->unique(['market_id', 'code']);
        });

        Schema::create('prices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->unsignedBigInteger('category_id')->nullable();
            $table->unsignedBigInteger('amount_minor');
            $table->char('currency', 3);
            $table->timestamp('effective_from');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->index(['product_id', 'category_id', 'effective_from']);
        });

        Schema::create('orders', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->unsignedBigInteger('market_id');
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('business_id')->nullable();
            $table->string('status', 12)->default('pending');
            $table->unsignedBigInteger('subtotal_minor');
            $table->unsignedBigInteger('discount_minor')->default(0);
            $table->unsignedBigInteger('tax_minor')->default(0);
            $table->unsignedBigInteger('total_minor');
            $table->char('currency', 3);
            $table->string('idempotency_key', 80)->unique();
            $table->string('offer', 24)->nullable();
            $table->unsignedBigInteger('promo_code_id')->nullable();
            $table->unsignedBigInteger('granted_by')->nullable();
            $table->text('grant_reason')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'created_at']);
            $table->index(['status', 'created_at']);
        });

        Schema::create('order_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->restrictOnDelete();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->unsignedBigInteger('price_id')->nullable();
            $table->unsignedBigInteger('listing_id')->nullable();
            $table->unsignedBigInteger('unit_price_minor');
            $table->unsignedSmallInteger('quantity')->default(1);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->index('listing_id');
        });

        Schema::create('payments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->restrictOnDelete();
            $table->string('gateway', 24);
            $table->string('gateway_reference', 120);
            $table->string('method', 24)->nullable();
            $table->unsignedBigInteger('amount_minor');
            $table->char('currency', 3);
            $table->string('status', 12);
            $table->json('raw_callback')->nullable();
            $table->unsignedBigInteger('fee_minor')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->unique(['gateway', 'gateway_reference']);
            $table->index('order_id');
        });

        Schema::create('ledger_entries', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('payment_id')->nullable();
            $table->string('account', 24);
            $table->string('direction', 6);
            $table->unsignedBigInteger('amount_minor');
            $table->char('currency', 3);
            $table->timestamp('occurred_at');
            $table->timestamp('created_at')->nullable();
            $table->index('order_id');
            $table->index(['account', 'occurred_at']);
        });

        Schema::create('listing_promotions', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('listing_id');
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->string('placement', 12);
            $table->foreignId('order_item_id')->constrained('order_items')->restrictOnDelete();
            $table->unsignedBigInteger('category_id');
            $table->unsignedBigInteger('district_id')->nullable();
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->string('status', 12);
            $table->unsignedInteger('impressions')->default(0);
            $table->unsignedInteger('clicks')->default(0);
            $table->timestamps();
            $table->index('listing_id');
            $table->index(['placement', 'status', 'ends_at']);
            // Named: the generated name is 68 characters, over MySQL's limit of 64.
            $table->index(['placement', 'category_id', 'district_id', 'starts_at'], 'listing_promotions_placement_place_start_index');
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE products ADD CONSTRAINT products_kind_check CHECK (kind IN ('boost','plan'))");
            DB::statement("ALTER TABLE orders ADD CONSTRAINT orders_status_check CHECK (status IN ('pending','paid','failed','cancelled','refunded'))");
            DB::statement('ALTER TABLE orders ADD CONSTRAINT orders_total_check CHECK (total_minor = subtotal_minor - discount_minor + tax_minor)');
            DB::statement("ALTER TABLE payments ADD CONSTRAINT payments_status_check CHECK (status IN ('confirmed','failed','mismatch'))");
            DB::statement("ALTER TABLE ledger_entries ADD CONSTRAINT ledger_entries_direction_check CHECK (direction IN ('debit','credit'))");
            DB::statement("ALTER TABLE listing_promotions ADD CONSTRAINT listing_promotions_status_check CHECK (status IN ('scheduled','active','ended','cancelled'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('listing_promotions');
        Schema::dropIfExists('ledger_entries');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('order_items');
        Schema::dropIfExists('orders');
        Schema::dropIfExists('prices');
        Schema::dropIfExists('products');
        Schema::dropIfExists('plans');
    }
};
