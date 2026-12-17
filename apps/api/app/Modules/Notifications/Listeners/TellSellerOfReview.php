<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Listeners;

use App\Modules\Notifications\Actions\Inbox;
use App\Modules\Notifications\Contracts\NoticeType;
use App\Modules\Trust\Events\ReviewPublished;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * Tells a seller a review of their ad went on the site (K-5-09): the ad and the rating, with a link
 * to their reviews, where they can answer. Never who wrote it. Queued.
 */
final class TellSellerOfReview implements ShouldQueue
{
    public function __construct(private readonly Inbox $inbox) {}

    public function handle(ReviewPublished $event): void
    {
        $this->inbox->notify($event->sellerId, NoticeType::ReviewReceived, ['title' => $event->listingTitle, 'count' => $event->rating, 'listing' => $event->listingPublicId]);
    }
}
