<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Ad photos (K-2-03, 11 §5 `listing_media`). A photo belongs to a draft while the ad is being
 * written, and to the listing once it is posted (K-2-08). The member is a plain number, with no
 * foreign key across modules (10 §5.2).
 *
 * Status: waiting (an upload URL was given), uploaded (queued for processing), ready (a clean
 * master and thumbnail are stored; the original is deleted), rejected (with the reason).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('listing_media', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->unsignedBigInteger('user_id');
            // A discarded draft leaves its photos without one; they are deleted with their files (model:prune).
            $table->foreignId('draft_id')->nullable()->constrained('listing_drafts')->nullOnDelete();
            $table->foreignId('listing_id')->nullable()->constrained('listings')->restrictOnDelete();
            $table->string('kind', 8)->default('image');
            $table->string('status', 12)->default('waiting');
            $table->string('rejection', 24)->nullable();
            // What the client said it would upload; the worker checks the bytes themselves.
            $table->string('upload_type', 32);
            $table->unsignedInteger('upload_bytes');
            // The clean master and thumbnail (WebP), on config('media.disk').
            $table->string('storage_key', 160)->nullable();
            $table->string('thumb_key', 160)->nullable();
            $table->unsignedSmallInteger('width')->nullable();
            $table->unsignedSmallInteger('height')->nullable();
            $table->unsignedInteger('bytes')->nullable();
            // Perceptual hash, 16 hexadecimal digits (duplicate and re-used photos, K-2-16).
            $table->char('phash', 16)->nullable();
            $table->unsignedTinyInteger('position')->default(0);
            $table->json('moderation_flags')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            $table->index(['draft_id', 'position']);
            $table->index(['listing_id', 'position']);
            $table->index('phash');
            $table->index(['status', 'updated_at']);
            $table->index(['user_id', 'created_at']);
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE listing_media ADD CONSTRAINT listing_media_status_check CHECK (status IN ('waiting','uploaded','ready','rejected'))");
            DB::statement("ALTER TABLE listing_media ADD CONSTRAINT listing_media_kind_check CHECK (kind IN ('image','video'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('listing_media');
    }
};
