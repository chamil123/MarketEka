<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A business's team answers its buyers from one inbox (K-5-04, BIZ-05): the team's chat list reads
 * the conversations of the business, the latest first. `business_id` is set when a conversation
 * about a verified business's ad starts (it was kept for this since K-4-01). The lead's status and
 * assignee live with Business's leads (`business_leads`), not here: a lead also comes from a number
 * shown or WhatsApp opened, without a conversation.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('conversations', function (Blueprint $table): void {
            $table->index(['business_id', 'last_message_at']);
        });
    }

    public function down(): void
    {
        Schema::table('conversations', function (Blueprint $table): void {
            $table->dropIndex(['business_id', 'last_message_at']);
        });
    }
};
