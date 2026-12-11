<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The data-driven catalogue (07, 11 §4): places, categories, attributes, options, the rules that
 * attach attributes to categories, units and safety notices. Everything a posting form, a filter
 * panel or an ad page shows comes from these rows, never from code (07 §1).
 *
 * Beyond 11 §4: `key` columns (stable machine names the seed importer matches on), `units`,
 * `attributes.depends_on_attribute_id`, `attributes.validation`, `attributes.is_fixed`, and
 * `category_attributes.options_subset` / `required_unless` (both used by data/catalogue).
 * Nothing is ever deleted: rows are retired (status = retired) so old ads keep their values.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('units', function (Blueprint $table): void {
            $table->id();
            $table->string('key', 16)->unique();
            $table->string('label_en', 32);
            $table->string('label_si', 32);
            $table->string('label_ta', 32);
            $table->string('dimension', 32);
            $table->unsignedInteger('factor_to_base')->default(1);
            $table->timestamps();
        });

        Schema::create('safety_notices', function (Blueprint $table): void {
            $table->id();
            $table->string('key', 32)->unique();
            $table->text('short_en');
            $table->text('short_si');
            $table->text('short_ta');
            $table->json('checklist_en');
            $table->json('checklist_si');
            $table->json('checklist_ta');
            $table->string('status', 16)->default('active');
            $table->timestamps();
        });

        Schema::create('locations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('market_id')->constrained('markets');
            $table->foreignId('parent_id')->nullable()->constrained('locations');
            $table->string('level', 16);
            $table->string('slug', 96);
            $table->string('name_en', 96);
            $table->string('name_si', 96);
            $table->string('name_ta', 96);
            $table->json('aliases');
            $table->decimal('lat', 9, 6)->nullable();
            $table->decimal('lng', 9, 6)->nullable();
            $table->string('postcode', 5)->nullable();
            $table->string('path', 64)->default('/');
            $table->unsignedInteger('live_listing_count')->default(0);
            $table->string('status', 16)->default('active');
            $table->timestamps();

            $table->unique(['market_id', 'slug']);
            $table->index('path');
            $table->index(['market_id', 'level', 'status']);
        });

        Schema::create('categories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('market_id')->constrained('markets');
            $table->foreignId('parent_id')->nullable()->constrained('categories');
            $table->string('key', 64);
            $table->string('slug', 64);
            $table->string('name_en', 96);
            $table->string('name_si', 96);
            $table->string('name_ta', 96);
            $table->string('path', 64)->default('/');
            $table->unsignedSmallInteger('position')->default(0);
            $table->string('icon', 32)->nullable();
            $table->json('allowed_ad_types');
            $table->string('review_mode', 16)->default('risk_based');
            $table->string('required_verification', 16)->default('phone');
            $table->boolean('price_required')->default(true);
            $table->unsignedBigInteger('price_min_minor')->nullable();
            $table->unsignedBigInteger('price_max_minor')->nullable();
            $table->unsignedSmallInteger('free_active_ads_private')->nullable(); // empty at launch (D9)
            $table->unsignedSmallInteger('ad_lifetime_days')->default(60);
            $table->unsignedTinyInteger('photo_min')->default(1);
            $table->unsignedTinyInteger('photo_max')->default(10);
            $table->foreignId('safety_notice_id')->nullable()->constrained('safety_notices');
            $table->text('seo_text_en')->nullable();
            $table->text('seo_text_si')->nullable();
            $table->text('seo_text_ta')->nullable();
            $table->string('status', 16)->default('active');
            $table->timestamps();

            $table->unique(['market_id', 'key']);
            $table->unique(['market_id', 'slug']);
            $table->index('path');
        });

        Schema::create('attributes', function (Blueprint $table): void {
            $table->id();
            $table->string('key', 48)->unique();
            $table->string('label_en', 96);
            $table->string('label_si', 96);
            $table->string('label_ta', 96);
            $table->string('type', 24);
            $table->string('group', 16)->default('details');
            $table->string('unit', 16)->nullable();
            $table->json('allowed_units');
            $table->json('validation');
            $table->foreignId('depends_on_attribute_id')->nullable()->constrained('attributes');
            $table->json('visible_when')->nullable();
            $table->text('help_en')->nullable();
            $table->text('help_si')->nullable();
            $table->text('help_ta')->nullable();
            $table->boolean('is_private')->default(false);
            $table->boolean('is_fixed')->default(false); // a fixed column on every ad (condition), 07 §2.5
            $table->string('status', 16)->default('active');
            $table->timestamps();
        });

        Schema::create('attribute_options', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('attribute_id')->constrained('attributes');
            $table->foreignId('parent_option_id')->nullable()->constrained('attribute_options');
            $table->string('value', 64);
            $table->string('label_en', 96);
            $table->string('label_si', 96);
            $table->string('label_ta', 96);
            $table->json('aliases');
            $table->unsignedSmallInteger('position')->default(0);
            $table->string('status', 16)->default('active');
            $table->timestamps();

            // Option values are unique per attribute (models are prefixed by brand: toyota_axio),
            // which avoids MySQL's "NULLs are never equal" hole in a unique index on a nullable parent.
            $table->unique(['attribute_id', 'value']);
            $table->index('parent_option_id');
        });

        Schema::create('category_attributes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('category_id')->constrained('categories');
            $table->foreignId('attribute_id')->constrained('attributes');
            $table->boolean('is_required')->default(false);
            $table->json('required_for_types');
            $table->json('required_unless')->nullable();
            $table->boolean('is_filterable')->default(false);
            $table->boolean('is_sortable')->default(false);
            $table->boolean('show_on_card')->default(false);
            $table->json('options_subset')->nullable();
            $table->json('validation')->nullable();
            $table->json('visible_when')->nullable();
            $table->string('group', 16)->default('details');
            $table->unsignedSmallInteger('position')->default(0);
            $table->boolean('inherited')->default(false);
            $table->string('status', 16)->default('active');
            $table->timestamps();

            $table->unique(['category_id', 'attribute_id']);
        });

        if (DB::getDriverName() === 'mysql') {
            // CHECK constraints (enforced since MySQL 8.0.16) and the multi-valued index on aliases (11 §1a)
            DB::statement("ALTER TABLE locations ADD CONSTRAINT locations_level_check CHECK (level IN ('province','district','city','area'))");
            DB::statement("ALTER TABLE categories ADD CONSTRAINT categories_review_mode_check CHECK (review_mode IN ('risk_based','always_manual','blocked'))");
            DB::statement("ALTER TABLE attributes ADD CONSTRAINT attributes_type_check CHECK (type IN ('select','multiselect','dependent_select','integer','decimal','year','boolean','text','date','location'))");
            foreach (['safety_notices', 'locations', 'categories', 'attributes', 'attribute_options', 'category_attributes'] as $statusTable) {
                DB::statement("ALTER TABLE {$statusTable} ADD CONSTRAINT {$statusTable}_status_check CHECK (status IN ('active','hidden','retired'))");
            }
            DB::statement('ALTER TABLE locations ADD INDEX locations_aliases_idx ((CAST(aliases AS CHAR(96) ARRAY)))');
        }
    }

    public function down(): void
    {
        foreach (['category_attributes', 'attribute_options', 'attributes', 'categories', 'locations', 'safety_notices', 'units'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
