<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Pages in three languages that staff keep (K-4-21, ADM-05; 11 §4 `pages`): the help pages
 * (`group` help, at /{lang}/help/{key}) and the about page (`group` about, key `about`).
 *
 * The body is plain text in the format of the terms and the privacy notice: a blank line between
 * paragraphs, "## " before a heading, "- " before a list item. Nothing in it becomes markup.
 * First loaded by `catalogue:import` from data/policy; a page is retired, never deleted. Kept for
 * good, its changes in the audit log (`catalogue.page.*`).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pages', function (Blueprint $table): void {
            $table->id();
            $table->string('key', 40)->unique();
            $table->string('group', 8);
            $table->string('title_en', 160);
            $table->string('title_si', 160);
            $table->string('title_ta', 160);
            $table->string('summary_en', 300);
            $table->string('summary_si', 300);
            $table->string('summary_ta', 300);
            $table->text('body_en');
            $table->text('body_si');
            $table->text('body_ta');
            $table->unsignedSmallInteger('position')->default(0);
            $table->string('status', 8)->default('active');
            $table->timestamps();

            $table->index(['group', 'status', 'position']);
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE pages ADD CONSTRAINT pages_group_check CHECK (`group` IN ('help','about'))");
            DB::statement("ALTER TABLE pages ADD CONSTRAINT pages_status_check CHECK (status IN ('active','retired'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('pages');
    }
};
