<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The chat's safety warnings (MSG-04, K-4-05, data/policy `chat_warnings`): the text in three
 * languages, who sees it (`shown_to`: both, buyer, seller, recipient), and how a message sets it
 * off (`detect`: first, link, terms). `terms` holds the trigger words, each with how it is written
 * ([{lang, term}], lang en, latn, si or ta), matched by App\Shared\I18n\Terms.
 *
 * Loaded by `catalogue:import`; a warning that leaves the pack is retired, not deleted, because
 * messages keep the keys of the warnings they set off.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chat_warnings', function (Blueprint $table): void {
            $table->id();
            $table->string('key', 32)->unique();
            $table->string('shown_to', 10);
            $table->string('detect', 8);
            $table->text('text_en');
            $table->text('text_si');
            $table->text('text_ta');
            $table->json('terms');
            $table->unsignedSmallInteger('position')->default(0);
            $table->string('status', 8)->default('active');
            $table->timestamps();
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE chat_warnings ADD CONSTRAINT chat_warnings_shown_to_check CHECK (shown_to IN ('both','buyer','seller','recipient'))");
            DB::statement("ALTER TABLE chat_warnings ADD CONSTRAINT chat_warnings_detect_check CHECK (detect IN ('first','link','terms'))");
            DB::statement("ALTER TABLE chat_warnings ADD CONSTRAINT chat_warnings_status_check CHECK (status IN ('active','retired'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('chat_warnings');
    }
};
