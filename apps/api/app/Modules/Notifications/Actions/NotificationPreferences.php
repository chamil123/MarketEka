<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Actions;

use App\Modules\Catalogue\Contracts\Markets;
use App\Modules\Notifications\Contracts\NoticeKind;
use App\Modules\Notifications\Models\NotificationPreference;
use App\Modules\Notifications\Models\NotificationSetting;
use App\Shared\Messaging\Channel;
use Carbon\CarbonInterface;

/**
 * What a member chose about being told (K-4-14, NTF-06; 10 §12 "channels from the user's
 * preferences"):
 *
 *   - per kind of notice (ads, messages, search alerts), email and push on or off: on until they
 *     turn one off. The notification centre always has every notice; notices about their account
 *     always reach every channel they have [A];
 *   - quiet hours: alerts on their devices arrive without sound or vibration at night
 *     (`messaging.push.quiet`, in the market's time); on until they turn them off [A].
 *
 * Marketing is consent, not a preference: Identity's ledger, read by the Notifier (BR10).
 */
final readonly class NotificationPreferences
{
    /** The channels a member chooses per kind; the centre is always on, SMS only for critical account notices. */
    public const array CHANNELS = [Channel::Email, Channel::Push];

    public function __construct(private Markets $markets) {}

    /**
     * Every choice of the member, the defaults filled in.
     *
     * @return array{choices: array<string, array<string, bool>>, quiet_hours: bool}
     */
    public function of(int $memberId): array
    {
        $rows = NotificationPreference::query()->where('user_id', $memberId)->get(['type', 'channel', 'enabled']);
        $choices = [];
        foreach (NoticeKind::cases() as $kind) {
            foreach (self::CHANNELS as $channel) {
                $row = $kind->chosen() ? $rows->first(fn (NotificationPreference $p): bool => $p->type === $kind->value && $p->channel === $channel->value) : null;
                $choices[$kind->value][$channel->value] = $row === null || $row->enabled;
            }
        }

        return [
            'choices' => $choices,
            'quiet_hours' => NotificationSetting::query()->find($memberId)->quiet_hours ?? true,
        ];
    }

    public function set(int $memberId, NoticeKind $kind, Channel $channel, bool $enabled): void
    {
        if (! $kind->chosen() || ! in_array($channel, self::CHANNELS, true)) {
            return;
        }
        NotificationPreference::query()->upsert(
            [['user_id' => $memberId, 'type' => $kind->value, 'channel' => $channel->value, 'enabled' => $enabled, 'updated_at' => now()]],
            ['user_id', 'type', 'channel'],
            ['enabled', 'updated_at'],
        );
    }

    public function setQuietHours(int $memberId, bool $on): void
    {
        NotificationSetting::query()->upsert([['user_id' => $memberId, 'quiet_hours' => $on, 'updated_at' => now()]], ['user_id'], ['quiet_hours', 'updated_at']);
    }

    /** Whether it is quiet for the member now: quiet hours on, and night in the market's time. */
    public function quietNow(bool $quietHours, ?CarbonInterface $at = null): bool
    {
        if (! $quietHours) {
            return false;
        }
        $local = ($at ?? now())->setTimezone($this->markets->default()->timezone)->format('H:i');
        ['from' => $from, 'to' => $to] = self::hours();

        // From 22:00 to 07:00 runs past midnight.
        return $from <= $to ? ($local >= $from && $local < $to) : ($local >= $from || $local < $to);
    }

    /** @return array{from: string, to: string} quiet hours in the market's time ("22:00") */
    public static function hours(): array
    {
        return [
            'from' => (string) config('messaging.push.quiet.from', '22:00'),
            'to' => (string) config('messaging.push.quiet.to', '07:00'),
        ];
    }
}
