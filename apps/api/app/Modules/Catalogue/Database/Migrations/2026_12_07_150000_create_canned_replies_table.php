<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Canned replies for moderators (K-L-04): ready sentences for the note to the seller (BR7), in
 * English, Sinhala and Tamil, so the seller reads it in their language whatever the moderator
 * reads. `rule_code`: the rule it is offered with, or null for any rule. First loaded by
 * `catalogue:import` from data/policy, then kept in the back office (`content.manage`); retired,
 * never deleted.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('canned_replies', function (Blueprint $table): void {
            $table->id();
            $table->string('key', 40)->unique();
            $table->char('rule_code', 3)->nullable()->index();
            $table->string('text_en', 500);
            $table->string('text_si', 500);
            $table->string('text_ta', 500);
            $table->unsignedSmallInteger('position')->default(0);
            $table->string('status', 8)->default('active');
            $table->timestamps();
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE canned_replies ADD CONSTRAINT canned_replies_status_check CHECK (status IN ('active','retired'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('canned_replies');
    }
};
