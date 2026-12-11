<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Actions;

use App\Modules\Identity\Contracts\Members;
use App\Modules\Identity\Contracts\MemberStatus;
use App\Modules\Notifications\Contracts\NoticeType;
use App\Modules\Notifications\Models\MemberNotification;
use App\Shared\Messaging\Channel;
use App\Shared\Messaging\MessageClass;
use App\Shared\Messaging\Notifier;
use App\Shared\Messaging\OutboundMessage;

/**
 * Tells a member something (K-2-22; 10 §12 "a typed notification; the channels from the member"):
 *
 *   - always in the notification centre;
 *   - by email too when they have a verified address, with a link to the page (NTF-03);
 *   - by web push too on each of their signed-in devices with alerts on (K-4-13, NTF-02), opening
 *     the page when tapped, without sound or vibration in their quiet hours;
 *   - email and push only for the kinds of notice they keep them on for (K-4-14, NTF-06); notices
 *     about their account always come;
 *   - by SMS too for a critical account notice (suspended, closed, active again), which they
 *     could not read on the site (NTF-04). No link: we never send links by SMS (BR11).
 *
 * All transactional.
 */
final readonly class Inbox
{
    public function __construct(
        private Members $members,
        private Notifier $notifier,
        private NoticeText $text,
        private PushDevices $push,
        private NotificationPreferences $preferences,
    ) {}

    /**
     * @param  array<string, string|int|null>  $data  see NoticeText
     */
    public function notify(int $memberId, NoticeType $type, array $data): void
    {
        $member = $this->members->find($memberId);
        if ($member === null || $member->status === MemberStatus::Deleted) {
            return;
        }
        MemberNotification::query()->create(['user_id' => $memberId, 'type' => $type, 'data' => $data, 'created_at' => now()]);

        $written = $this->text->of($type, $data, $member->locale);
        $preferences = $this->preferences->of($memberId);
        $wants = $preferences['choices'][$type->kind()->value];
        if ($member->verifiedEmail !== null && $wants['email']) {
            $link = config('messaging.website_url').'/'.$member->locale->value.$written['path'];
            $this->notifier->send(new OutboundMessage(Channel::Email, $member->verifiedEmail, 'notice_email', [...$written, 'link' => $link], $member->locale, MessageClass::Transactional, $memberId));
        }

        if ($type->pushed() && $wants['push']) {
            $silent = $this->preferences->quietNow($preferences['quiet_hours']);
            $this->push->push($memberId, $member->locale, $written['title'], $written['text'], '/'.$member->locale->value.$written['path'], $silent);
        }

        $phone = array_values($member->verifiedPhones)[0] ?? null;
        if ($type->critical() && $phone !== null) {
            $date = $this->text->date($data, $member->locale);
            // A suspension until lifted has no date: its own, shorter message.
            $template = 'sms_'.$type->value.($type === NoticeType::AccountSuspended && $date === null ? '_open' : '');
            $params = array_filter(['code' => (string) ($data['code'] ?? ''), 'date' => (string) $date], static fn (string $value): bool => $value !== '');
            $this->notifier->send(new OutboundMessage(Channel::Sms, $phone, $template, $params, $member->locale, MessageClass::Transactional, $memberId));
        }
    }
}
