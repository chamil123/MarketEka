<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Contracts;

/**
 * The kinds of notice: the notification centre's filters (09 §5.7), and what a member chooses
 * channels for (K-4-14, NTF-06).
 */
enum NoticeKind: string
{
    case Ads = 'ads';
    case Messages = 'messages';
    case Alerts = 'alerts';
    case Account = 'account';

    /** The member chooses its channels. Notices about their account always reach them [A]. */
    public function chosen(): bool
    {
        return $this !== self::Account;
    }

    /** @return list<self> */
    public static function chosenKinds(): array
    {
        return array_values(array_filter(self::cases(), static fn (self $kind): bool => $kind->chosen()));
    }
}
