<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * A consent row can be written by Marketeka itself (`system`): when an account closes, marketing
 * is turned off in the ledger for it (K-4-18, BR10).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE consents DROP CHECK consents_channel_check');
            DB::statement("ALTER TABLE consents ADD CONSTRAINT consents_channel_check CHECK (channel IN ('web','app','system'))");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE consents DROP CHECK consents_channel_check');
            DB::statement("ALTER TABLE consents ADD CONSTRAINT consents_channel_check CHECK (channel IN ('web','app'))");
        }
    }
};
