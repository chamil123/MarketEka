<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Actions;

use App\Modules\Notifications\Models\MemberNotification;
use App\Modules\Notifications\Models\OutboundMessageLog;
use App\Shared\Retention\Retention;
use App\Shared\Retention\RetentionTask;

/**
 * Notices' periods (K-4-19; 11 §11).
 *
 * - notices: the notification centre's items, 6 months.
 * - outbound_messages: the log of each message sent (never its text), 12 months.
 */
final readonly class NotificationsRetention implements RetentionTask
{
    public function rules(): array
    {
        return [
            'notices' => static fn (): int => Retention::delete(MemberNotification::query()->where('created_at', '<', Retention::before('notices'))),
            'outbound_messages' => static fn (): int => Retention::delete(OutboundMessageLog::query()->where('created_at', '<', Retention::before('outbound_messages'))),
        ];
    }
}
