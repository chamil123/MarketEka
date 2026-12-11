<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Each time a seller's number was shown or WhatsApp opened (K-4-03, 11 §7 `contact_reveals`): for
 * the limits, the seller's lead counts, and later the right to review. The ad and the viewer are
 * plain numbers, with no foreign key across modules (10 §5.2). No address is kept: only a keyed
 * hash of it. Deleted after 12 months.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contact_reveals', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('listing_id');
            $table->unsignedBigInteger('viewer_user_id')->nullable();
            // A keyed hash of the visitor's device cookie, when there is one.
            $table->char('viewer_fingerprint', 64)->nullable();
            $table->string('kind', 8);
            $table->char('ip_hash', 64);
            $table->timestamp('created_at');

            $table->index(['listing_id', 'created_at']);
            $table->index(['viewer_user_id', 'created_at']);
            $table->index(['ip_hash', 'created_at']);
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE contact_reveals ADD CONSTRAINT contact_reveals_kind_check CHECK (kind IN ('phone','whatsapp'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('contact_reveals');
    }
};
