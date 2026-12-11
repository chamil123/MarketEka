<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Http\Controllers;

use App\Modules\Identity\Contracts\Members;
use App\Modules\Notifications\Actions\NotificationPreferences;
use App\Modules\Notifications\Contracts\NoticeKind;
use App\Shared\Limits\Limits;
use App\Shared\Limits\TooManyAttempts;
use App\Shared\Messaging\Channel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The member's notification settings (K-4-14, NTF-06; 09 §5.7 "channels per type"): for each kind
 * of notice, email and push on or off, and quiet hours. The notification centre always has every
 * notice, and notices about the account always come. Offers and news are marketing consent:
 * `POST /me/consents/marketing`.
 */
final class NotificationSettingsController
{
    public function __construct(
        private readonly NotificationPreferences $preferences,
        private readonly Members $members,
        private readonly Limits $limits,
    ) {}

    /**
     * The member's choices, the defaults filled in.
     */
    public function show(Request $request): JsonResponse
    {
        return $this->state(self::member($request));
    }

    /**
     * Changes one choice: a kind of notice on a channel (`kind`, `channel`, `enabled`), or quiet
     * hours (`quiet_hours`). Answers with every choice.
     *
     * @throws ValidationException kind, channel, enabled, quiet_hours
     * @throws TooManyAttempts notification_settings
     */
    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            // ads, messages or alerts; notices about the account always come.
            'kind' => ['required_with:channel,enabled', Rule::enum(NoticeKind::class)->only(NoticeKind::chosenKinds())],
            'channel' => ['required_with:kind', Rule::in([Channel::Email->value, Channel::Push->value])],
            'enabled' => ['required_with:kind', 'boolean'],
            // Alerts on devices without sound or vibration at night.
            'quiet_hours' => ['sometimes', 'boolean'],
        ]);
        $this->limits->hit('notification_settings', $request);
        $member = self::member($request);

        if (isset($data['kind'])) {
            $this->preferences->set($member, NoticeKind::from((string) $data['kind']), Channel::from((string) $data['channel']), (bool) $data['enabled']);
        }
        if (isset($data['quiet_hours'])) {
            $this->preferences->setQuietHours($member, (bool) $data['quiet_hours']);
        }

        return $this->state($member);
    }

    private function state(int $member): JsonResponse
    {
        ['choices' => $choices, 'quiet_hours' => $quiet] = $this->preferences->of($member);
        $kinds = [];
        foreach (NoticeKind::cases() as $kind) {
            $kinds[] = [
                /** @var 'ads'|'messages'|'alerts'|'account' */
                'kind' => $kind->value,
                'email' => (bool) $choices[$kind->value]['email'],
                'push' => (bool) $choices[$kind->value]['push'],
                // Not a choice: notices about the account always come.
                'fixed' => ! $kind->chosen(),
            ];
        }
        ['from' => $from, 'to' => $to] = NotificationPreferences::hours();

        return response()->json([
            'data' => [
                'kinds' => $kinds,
                // The member has a verified email address, so the email choices reach someone.
                'email' => $this->members->find($member)?->verifiedEmail !== null,
                'quiet_hours' => [
                    'on' => $quiet,
                    // In the market's time, "22:00".
                    'from' => $from,
                    'to' => $to,
                ],
            ],
        ]);
    }

    private static function member(Request $request): int
    {
        return (int) $request->user()?->getAuthIdentifier();
    }
}
