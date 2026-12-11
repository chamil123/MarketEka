<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The ads (K-2-01, 11 §5): listings, their status and price histories (append-only), and the
 * drafts of the posting wizard. References to other modules (member, category, places, market)
 * are plain numbers, with no foreign key across modules (10 §5.2).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('listings', function (Blueprint $table): void {
            // Identity
            $table->id();
            $table->ulid('public_id')->unique();
            $table->unsignedBigInteger('market_id');
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('business_id')->nullable();
            $table->unsignedBigInteger('category_id');
            $table->string('ad_type', 16);

            // Content, as the seller wrote it, with the script it is written in (sinh, taml, latn, mixed)
            $table->string('title', 150);
            $table->text('description');
            $table->string('text_script', 8)->nullable();
            $table->string('slug', 160);

            // Price: whole rupees, in minor units (11 §1)
            $table->unsignedBigInteger('price_minor')->nullable();
            $table->char('currency', 3);
            $table->string('price_period', 8)->nullable();
            $table->boolean('is_negotiable')->default(false);

            // Fixed facets
            $table->string('condition', 16)->nullable();
            $table->string('seller_kind', 8);

            // Place (Catalogue locations); the point is approximate
            $table->unsignedBigInteger('province_id')->nullable();
            $table->unsignedBigInteger('district_id')->nullable();
            $table->unsignedBigInteger('city_id')->nullable();
            $table->decimal('lat', 9, 6)->nullable();
            $table->decimal('lng', 9, 6)->nullable();

            // The category's fields (11 §5 "attributes"; renamed: Eloquent models use that name), checked by
            // Catalogue's AttributeRules; private ones (chassis number, IMEI) encrypted
            $table->json('attribute_values');
            $table->text('private_values')->nullable();

            // Contact: verified numbers of the seller only (BR5)
            $table->json('contact_phone_ids');
            $table->boolean('allow_chat')->default(true);
            $table->boolean('allow_whatsapp')->default(false);

            // Lifecycle
            $table->string('status', 16)->default('draft');
            $table->timestamp('published_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('sold_at')->nullable();
            $table->unsignedSmallInteger('renewed_count')->default(0);

            // Quality and risk
            $table->unsignedTinyInteger('quality_score')->nullable();
            $table->unsignedTinyInteger('risk_score')->nullable();
            $table->char('content_hash', 64)->nullable();
            $table->unsignedBigInteger('cover_media_id')->nullable();
            $table->unsignedSmallInteger('media_count')->default(0);

            // Counters
            $table->unsignedInteger('view_count')->default(0);
            $table->unsignedInteger('reveal_count')->default(0);
            $table->unsignedInteger('chat_count')->default(0);
            $table->unsignedInteger('favourite_count')->default(0);

            $table->timestamps();
            $table->softDeletes();

            $table->index(['user_id', 'status']);
            $table->index(['business_id', 'status']);
            $table->index(['status', 'category_id', 'city_id', 'published_at']);
            $table->index(['status', 'expires_at']);
            $table->index(['content_hash', 'user_id']);
        });

        Schema::create('listing_status_history', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('listing_id')->constrained('listings')->restrictOnDelete();
            $table->string('from_status', 16)->nullable();
            $table->string('to_status', 16);
            $table->string('actor_type', 8);
            $table->unsignedBigInteger('actor_id')->nullable();
            // The published rule a return or removal names (BR7), such as C04.
            $table->string('rule_code', 8)->nullable();
            $table->string('note', 500)->nullable();
            $table->timestamp('created_at');
            $table->index(['listing_id', 'created_at']);
        });

        Schema::create('listing_price_history', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('listing_id')->constrained('listings')->restrictOnDelete();
            $table->unsignedBigInteger('price_minor')->nullable();
            $table->timestamp('changed_at');
            $table->index(['listing_id', 'changed_at']);
        });

        Schema::create('listing_drafts', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('category_id');
            $table->string('ad_type', 16);
            $table->json('payload');
            $table->unsignedTinyInteger('step')->default(1);
            $table->timestamps();
            $table->index(['user_id', 'updated_at']);
            $table->index('updated_at');
        });

        if (DB::getDriverName() === 'mysql') {
            $statuses = "'draft','pending_review','live','returned','paused','sold','expired','removed'";
            $types = "'sell','rent','wanted','service','job'";
            DB::statement("ALTER TABLE listings ADD CONSTRAINT listings_status_check CHECK (status IN ({$statuses}))");
            DB::statement("ALTER TABLE listings ADD CONSTRAINT listings_ad_type_check CHECK (ad_type IN ({$types}))");
            DB::statement("ALTER TABLE listings ADD CONSTRAINT listings_seller_kind_check CHECK (seller_kind IN ('private','trader'))");
            DB::statement('ALTER TABLE listings ADD CONSTRAINT listings_expiry_check CHECK (expires_at IS NULL OR published_at IS NULL OR expires_at > published_at)');
            DB::statement("ALTER TABLE listing_status_history ADD CONSTRAINT listing_status_history_to_check CHECK (to_status IN ({$statuses}))");
            DB::statement("ALTER TABLE listing_drafts ADD CONSTRAINT listing_drafts_ad_type_check CHECK (ad_type IN ({$types}))");
            // A basic search fallback until the search engine (K-3); its quality on Sinhala and Tamil is not verified [NV].
            DB::statement('ALTER TABLE listings ADD FULLTEXT listings_title_fulltext (title) WITH PARSER ngram');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('listing_drafts');
        Schema::dropIfExists('listing_price_history');
        Schema::dropIfExists('listing_status_history');
        Schema::dropIfExists('listings');
    }
};
