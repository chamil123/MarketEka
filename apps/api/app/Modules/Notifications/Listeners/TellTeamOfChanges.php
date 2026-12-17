<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Listeners;

use App\Modules\Business\Contracts\TeamChange;
use App\Modules\Business\Events\TeamChanged;
use App\Modules\Identity\Contracts\Members;
use App\Modules\Notifications\Actions\Inbox;
use App\Modules\Notifications\Contracts\NoticeType;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * Tells whoever a change in a business's team concerns (K-5-02): the member invited (in the
 * notification centre, by email and on their devices; never by SMS, and never with a link in a
 * text message, BR11), removed or given another role; the owner when someone joins or leaves.
 */
final class TellTeamOfChanges implements ShouldQueue
{
    public function __construct(
        private readonly Inbox $inbox,
        private readonly Members $members,
    ) {}

    public function handle(TeamChanged $event): void
    {
        $data = ['title' => $event->businessName, 'role' => $event->role->value];
        match ($event->change) {
            TeamChange::Invited => $this->inbox->notify($event->memberId, NoticeType::TeamInvited, $data),
            TeamChange::Removed => $this->inbox->notify($event->memberId, NoticeType::TeamRemoved, $data),
            TeamChange::RoleChanged => $this->inbox->notify($event->memberId, NoticeType::TeamRoleChanged, $data),
            TeamChange::Joined => $this->inbox->notify($event->ownerId, NoticeType::TeamJoined, [...$data, 'name' => $this->members->find($event->memberId)?->displayName]),
            TeamChange::Left => $this->inbox->notify($event->ownerId, NoticeType::TeamLeft, [...$data, 'name' => $this->members->find($event->memberId)?->displayName]),
        };
    }
}
