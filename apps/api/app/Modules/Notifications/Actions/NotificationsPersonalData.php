<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Actions;

use App\Modules\Identity\Contracts\Members;
use App\Modules\Notifications\Models\MemberNotification;
use App\Modules\Notifications\Models\NotificationPreference;
use App\Modules\Notifications\Models\NotificationSetting;
use App\Modules\Notifications\Models\OutboundMessageLog;
use App\Modules\Notifications\Models\PushSubscription;
use App\Shared\I18n\Locale;
use App\Shared\Privacy\PersonalData;

/**
 * A member's notices, their choices of how to be told, and the devices that get alerts (K-4-18;
 * 11 §12). Closing removes them all, so nothing reaches a closed account. The log of what was sent
 * (bodies are never stored; the address only as a hash) stays its 12 months, no longer linked to
 * the member once erased.
 */
final readonly class NotificationsPersonalData implements PersonalData
{
    public function __construct(
        private Members $members,
        private NoticeText $text,
        private NotificationPreferences $preferences,
    ) {}

    public function name(): string
    {
        return 'notifications';
    }

    public function export(int $memberId): array
    {
        $locale = $this->members->find($memberId)->locale ?? Locale::English;
        $preferences = $this->preferences->of($memberId);

        return array_filter([
            'notices' => MemberNotification::query()->where('user_id', $memberId)->orderByDesc('id')->get()->map(function (MemberNotification $notice) use ($locale): array {
                $written = $this->text->of($notice->type, $notice->data, $locale);

                return [
                    'kind' => $notice->type->value,
                    'title' => $written['title'],
                    'text' => $written['text'],
                    'at' => $notice->created_at->toIso8601ZuluString(),
                    'read_at' => $notice->read_at?->toIso8601ZuluString(),
                ];
            })->all(),
            'notice_choices' => ['by_kind' => $preferences['choices'], 'quiet_hours' => $preferences['quiet_hours']],
            'alert_devices' => PushSubscription::query()->where('user_id', $memberId)->orderBy('id')->get()->map(static fn (PushSubscription $device): array => [
                'device' => $device->device_label,
                'kind' => $device->kind,
                'since' => $device->created_at->toIso8601ZuluString(),
                'last_alert_at' => $device->last_ok_at?->toIso8601ZuluString(),
            ])->all(),
        ], static fn (array $rows): bool => $rows !== []);
    }

    public function close(int $memberId): void
    {
        $this->forget($memberId);
    }

    public function erase(int $memberId): int
    {
        return $this->forget($memberId) + OutboundMessageLog::query()->where('user_id', $memberId)->update(['user_id' => null]);
    }

    private function forget(int $memberId): int
    {
        return PushSubscription::query()->where('user_id', $memberId)->delete()
            + NotificationPreference::query()->where('user_id', $memberId)->delete()
            + NotificationSetting::query()->where('user_id', $memberId)->delete()
            + MemberNotification::query()->where('user_id', $memberId)->delete();
    }
}
