<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The numbers of banned accounts whose data was erased (K-4-18; 11 §3 `user_phones` "kept hashed
 * to stop a banned number rejoining", 11 §11 sanctions "a hash of the banned phone numbers"): a
 * keyed hash of the number, never the number, until `until` (the period `banned_numbers` of config/retention.php).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('blocked_numbers', function (Blueprint $table): void {
            $table->char('hash', 64)->primary();
            $table->timestamp('until')->index();
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('blocked_numbers');
    }
};
