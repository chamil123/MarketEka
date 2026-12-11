<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * App devices in `push_subscriptions` (K-4-24, PLT-03): `kind` web (a browser's web push
 * subscription, K-4-13) or app (an Android or iPhone app's Firebase token, kept in `endpoint`,
 * with its `platform`). An app has no browser keys.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('push_subscriptions', function (Blueprint $table): void {
            $table->string('kind', 8)->default('web')->after('device_id');
            $table->string('platform', 8)->nullable()->after('kind');
            $table->text('p256dh')->nullable()->change();
            $table->text('auth')->nullable()->change();
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE push_subscriptions ADD CONSTRAINT push_subscriptions_kind_check CHECK (kind IN ('web','app') AND (kind = 'web' OR platform IN ('android','ios')))");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE push_subscriptions DROP CHECK push_subscriptions_kind_check');
        }
        DB::table('push_subscriptions')->where('kind', 'app')->delete();
        Schema::table('push_subscriptions', function (Blueprint $table): void {
            $table->dropColumn(['kind', 'platform']);
        });
    }
};
