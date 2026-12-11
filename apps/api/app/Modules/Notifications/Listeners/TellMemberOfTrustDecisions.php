<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Listeners;

use App\Modules\Identity\Contracts\Members;
use App\Modules\Listings\Contracts\ListingStates;
use App\Modules\Notifications\Actions\Inbox;
use App\Modules\Notifications\Contracts\NoticeType;
use App\Modules\Trust\Contracts\SanctionType;
use App\Modules\Trust\Events\AppealDecided;
use App\Modules\Trust\Events\SanctionChanged;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * Tells members what Trust decided about them (K-2-22): an appeal that was upheld (one that was
 * overturned is told as the ad coming back), a warning, a block on new ads (from 5 strikes, with the
 * ads off the site, and their return when it ends), a suspension or ban, and the account being
 * active again once no suspension or ban is left. Queued.
 */
final class TellMemberOfTrustDecisions implements ShouldQueue
{
    public function __construct(
        private readonly Inbox $inbox,
        private readonly ListingStates $ads,
        private readonly Members $members,
    ) {}

    public function handle(AppealDecided|SanctionChanged $event): void
    {
        if ($event instanceof AppealDecided) {
            $ad = $event->upheld ? $this->ads->findById($event->listingId) : null;
            if ($ad !== null) {
                $this->inbox->notify($event->sellerId, NoticeType::AppealUpheld, ['listing' => $ad->publicId, 'title' => $ad->title]);
            }

            return;
        }

        $until = $event->endsAt?->toIso8601ZuluString();
        if ($event->change === SanctionChanged::IMPOSED) {
            [$type, $data] = match ($event->type) {
                SanctionType::Warning => [NoticeType::AccountWarned, ['code' => $event->ruleCode]],
                SanctionType::PostingBlock => [$event->pausesAds ? NoticeType::AdsPaused : NoticeType::PostingBlocked, ['date' => $until]],
                SanctionType::Suspension => [NoticeType::AccountSuspended, ['code' => $event->ruleCode, 'date' => $until]],
                SanctionType::Ban => [NoticeType::AccountBanned, ['code' => $event->ruleCode]],
            };
            $this->inbox->notify($event->memberId, $type, $data);

            return;
        }

        // Lifted or ended: told only when the account is active again (another suspension may remain).
        $restores = $event->type === SanctionType::Suspension || $event->type === SanctionType::Ban;
        if ($restores && $this->members->find($event->memberId)?->isActive() === true) {
            $this->inbox->notify($event->memberId, NoticeType::AccountRestored, []);
        }
        // A block that held the ads: they are back, unless the account is suspended now.
        if ($event->type === SanctionType::PostingBlock && $event->pausesAds && $this->members->find($event->memberId)?->isActive() === true) {
            $this->inbox->notify($event->memberId, NoticeType::AdsBack, []);
        }
    }
}
