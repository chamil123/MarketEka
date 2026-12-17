<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A business's stock files (K-5-06, LST-12; 11 §9): one job per file, one row per line of it.
 *
 * - `import_jobs`: who uploaded what for which category and kind of ad, and how it went. `status`
 *   checked (read and checked; nothing made yet) or imported (its right rows became drafts).
 *   `total`, `ready` (rows that passed the check), `failed` (rows with something to fix) and
 *   `created` (drafts made). The file itself is not kept [A]: its rows are.
 * - `import_rows`: the line's number in the file, its cells by column key, what to fix by column
 *   (null when right), and the draft made from it (its public id; Listings owns drafts).
 *
 * Retention (config/retention.php): rows 30 days after the upload, jobs 12 months.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('import_jobs', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('category_id');
            $table->string('ad_type', 12);
            $table->string('file_name', 160);
            // csv, xlsx
            $table->string('format', 8);
            // checked, imported
            $table->string('status', 12)->default('checked');
            $table->unsignedInteger('total')->default(0);
            $table->unsignedInteger('ready')->default(0);
            $table->unsignedInteger('failed')->default(0);
            $table->unsignedInteger('created')->default(0);
            // Headings of the file that name no column.
            $table->json('ignored_columns')->nullable();
            $table->timestamp('imported_at')->nullable();
            $table->timestamps();

            $table->index(['business_id', 'id']);
            $table->index('user_id');
            $table->index('created_at');
        });

        Schema::create('import_rows', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('import_job_id')->constrained('import_jobs')->cascadeOnDelete();
            $table->unsignedInteger('line');
            $table->json('cells');
            $table->json('errors')->nullable();
            $table->ulid('draft_ref')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->unique(['import_job_id', 'line']);
            $table->index('created_at');
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE import_jobs ADD CONSTRAINT import_jobs_status_check CHECK (status IN ('checked','imported'))");
            DB::statement("ALTER TABLE import_jobs ADD CONSTRAINT import_jobs_format_check CHECK (format IN ('csv','xlsx'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('import_rows');
        Schema::dropIfExists('import_jobs');
    }
};
