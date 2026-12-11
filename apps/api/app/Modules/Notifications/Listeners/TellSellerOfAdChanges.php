<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Listeners;

use App\Modules\Listings\Contracts\ListingStates;
use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Listings\Events\ListingEndingSoon;
use App\Modules\Listings\Events\ListingStatusChanged;
use App\Modules\Notifications\Actions\Inbox;
use App\Modules\Notifications\Contracts\NoticeType;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * Tells sellers what happened to their ads (K-2-22; 09 §5.5 "a notification when it changes"):
 * live after review, returned or removed under a rule, back on the site after an appeal or a
 * second look, ending soon (K-2-15), ended. Their own moves (pause, sold, renew, send for review)
 * are not told back to them. Queued.
 */
final class TellSellerOfAdChanges implements ShouldQueue
{
    public function __construct(
        private readonly Inbox $inbox,
        private readonly ListingStates $ads,
    ) {}

    public function shouldQueue(ListingStatusChanged|ListingEndingSoon $event): bool
    {
        return $event instanceof ListingEndingSoon || self::noticeFor($event) !== null;
    }

    public function handle(ListingStatusChanged|ListingEndingSoon $event): void
    {
        if ($event instanceof ListingEndingSoon) {
            $this->inbox->notify($event->sellerId, NoticeType::AdEnding, [
                'listing' => $event->publicId, 'title' => $event->title, 'days' => $event->days, 'date' => $event->expiresAt->toIso8601ZuluString(),
            ]);

            return;
        }

        $type = self::noticeFor($event);
        $ad = $type === null ? null : $this->ads->findById($event->listingId);
        if ($type === null || $ad === null) {
            return;
        }
        $data = ['listing' => $ad->publicId, 'title' => $ad->title];
        if ($type === NoticeType::AdReturned || $type === NoticeType::AdRemoved) {
            $data['code'] = $ad->ruleCode;
        }
        if ($type === NoticeType::AdLive) {
            $data['date'] = $ad->expiresAt?->toIso8601ZuluString();
        }
        $this->inbox->notify($event->sellerId, $type, $data);
    }

    private static function noticeFor(ListingStatusChanged $event): ?NoticeType
    {
        return match (true) {
            $event->to === ListingStatus::Live && $event->from === ListingStatus::PendingReview => NoticeType::AdLive,
            $event->to === ListingStatus::Live && $event->from?->canBeReinstated() === true => NoticeType::AdReinstated,
            $event->to === ListingStatus::Returned => NoticeType::AdReturned,
            $event->to === ListingStatus::Removed => NoticeType::AdRemoved,
            $event->to === ListingStatus::Expired => NoticeType::AdEnded,
            default => null,
        };
    }
}
