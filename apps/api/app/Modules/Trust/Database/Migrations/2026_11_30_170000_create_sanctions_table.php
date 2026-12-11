<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Sanctions on member accounts (K-2-21, 11 §8, MODERATION.md §4): warnings, blocks on new ads,
 * suspensions and bans. Each names a published rule and, when staff impose it, why. Automatic ones
 * (a block from strikes, a suspension after a severe removal) have no staff member and point at the
 * decision that caused them. A sanction ends on its date or when lifted, with the reason.
 * The member is a plain number, with no foreign key across modules. Kept 5 years (11 §8).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sanctions', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id');
            // warning, posting_block, suspension, ban
            $table->string('type', 16);
            $table->char('rule_code', 3)->nullable();
            // Why, for staff: required when staff impose it.
            $table->text('reason')->nullable();
            // Null: automatic.
            $table->unsignedBigInteger('staff_id')->nullable();
            // The moderation decision that caused it (strikes, a severe removal).
            $table->unsignedBigInteger('decision_id')->nullable();
            $table->timestamp('starts_at');
            // Null: until lifted (and for a warning, which has no duration).
            $table->timestamp('ends_at')->nullable();
            $table->timestamp('lifted_at')->nullable();
            // Null with lifted_at set: it ended on its date.
            $table->unsignedBigInteger('lifted_by')->nullable();
            $table->string('lift_reason', 500)->nullable();
            $table->timestamp('created_at');

            $table->index(['user_id', 'created_at']);
            $table->index(['type', 'lifted_at', 'ends_at']);
            $table->index('decision_id');
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE sanctions ADD CONSTRAINT sanctions_type_check CHECK (type IN ('warning','posting_block','suspension','ban'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('sanctions');
    }
};
