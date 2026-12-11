<?php

declare(strict_types=1);

namespace App\Modules\Messaging\Broadcasting;

use App\Modules\Identity\Contracts\Members;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/**
 * Live delivery (K-4-01 part 2): "this conversation changed", on the private channel of each
 * member it concerns, chat.{member's public id}. `what` is message (a new one), delivered (the
 * other side's app received them: told to the sender only, K-4-02), read (the other side saw
 * them) or status (blocked or open again, K-4-07). The website then asks the API for the conversation again, as it would on a
 * refresh: the socket never carries a message's text or anything the API would not show.
 *
 * Queued, so a WebSocket server that is down never fails a message; sent after the transaction,
 * so the page that asks again finds the message.
 */
final class ConversationChanged implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    /**
     * @param  'message'|'delivered'|'read'|'status'  $what
     * @param  list<int>  $memberIds
     */
    public function __construct(
        public readonly string $conversationId,
        public readonly string $what,
        public readonly array $memberIds,
    ) {}

    /** @return list<PrivateChannel> */
    public function broadcastOn(): array
    {
        $members = app(Members::class);
        $channels = [];
        foreach (array_unique($this->memberIds) as $id) {
            $member = $members->find($id);
            if ($member !== null) {
                $channels[] = new PrivateChannel(ChatChannel::name($member->publicId));
            }
        }

        return $channels;
    }

    public function broadcastAs(): string
    {
        return 'conversation.changed';
    }

    /** @return array{conversation: string, what: string} */
    public function broadcastWith(): array
    {
        return ['conversation' => $this->conversationId, 'what' => $this->what];
    }
}
