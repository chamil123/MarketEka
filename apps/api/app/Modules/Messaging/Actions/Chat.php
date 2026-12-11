<?php

declare(strict_types=1);

namespace App\Modules\Messaging\Actions;

use App\Modules\Identity\Contracts\Members;
use App\Modules\Listings\Contracts\AdContacts;
use App\Modules\Listings\Contracts\AdStat;
use App\Modules\Listings\Contracts\AdStats;
use App\Modules\Messaging\Broadcasting\ConversationChanged;
use App\Modules\Messaging\Events\ConversationRead;
use App\Modules\Messaging\Events\MessageSent;
use App\Modules\Messaging\Models\Conversation;
use App\Modules\Messaging\Models\Message;
use App\Shared\Http\ApiException;
use App\Shared\I18n\Text;
use App\Shared\Limits\Limits;
use App\Shared\Limits\TooManyAttempts;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Chat between a buyer and a seller about one ad (K-4-01, MSG-01, FR-M3).
 *
 *   - A buyer starts a conversation from a live ad, never their own; a second start about the
 *     same ad continues the same conversation (one per ad and buyer, 11 §7).
 *   - Either side writes while the conversation is open and the other side can still be reached
 *     (an active account). The ad may have been sold since: the conversation goes on.
 *   - Messages are the members' own words: normalised (Text::normalize), at most
 *     `chat.message_max` letters, stored as written with the script they are in.
 *   - Limits: a new conversation counts against `first_messages`, or `first_messages_new` for an
 *     account younger than `chat.new_member_days` (K-4-07); every message against
 *     `chat_messages` (config/limits.php).
 *   - While either side has blocked the other (Blocks, K-4-07), neither writes to the other and
 *     no new conversation starts between them.
 *   - The other side's unread count goes up with each message, and back to 0 when they read.
 *   - Both sides hear of each change on their private channel (ConversationChanged, K-4-01
 *     part 2): a new message, or the other side reading theirs. The sender also hears when their
 *     messages reach the other side's app (K-4-02, "Delivered").
 *   - Each message is read for the policy pack's safety warnings when it is stored (K-4-05,
 *     SafetyWarnings): the keys of those it sets off are kept in `meta.warnings`.
 *   - On a weak signal a device may send the same message again, not knowing whether the first
 *     try arrived (K-4-02). With the same `key`, the message is stored once: sending it again
 *     answers the message already stored, and counts against no limit.
 */
final class Chat
{
    public function __construct(
        private readonly AdContacts $ads,
        private readonly Members $members,
        private readonly Limits $limits,
        private readonly SafetyWarnings $safety,
        private readonly AdStats $stats,
    ) {}

    /**
     * @throws ApiException not_found (the ad is not live), own_ad (422), blocked_by_you (409), member_unavailable (409), message_empty (422)
     * @throws TooManyAttempts first_messages, first_messages_new, chat_messages
     */
    public function start(int $buyerId, string $adId, string $body, Request $request, ?string $key = null): Conversation
    {
        $text = self::text($body);
        $ad = $this->ads->of($adId) ?? throw new ApiException('not_found', 'errors.not_found', 404);
        if ($ad->sellerId === $buyerId) {
            throw new ApiException('own_ad', 'messaging::errors.own_ad', 422);
        }

        $conversation = Conversation::query()->where('listing_id', $ad->listingId)->where('buyer_id', $buyerId)->first();
        if ($conversation !== null && $key !== null && self::sentBefore($conversation, $buyerId, $key) !== null) {
            // Sent again after a lost answer: the first try arrived.
            return $conversation;
        }
        Blocks::ensureNone($buyerId, $ad->sellerId);
        $this->reachable($ad->sellerId);

        if ($conversation === null) {
            $this->limits->hit($this->isNew($buyerId) ? 'first_messages_new' : 'first_messages', $request);
            try {
                $conversation = Conversation::query()->create(['listing_id' => $ad->listingId, 'buyer_id' => $buyerId, 'seller_id' => $ad->sellerId, 'status' => Conversation::OPEN]);
                // A chat for the seller's figures (K-4-16).
                $this->stats->count($ad->listingId, AdStat::Chat);
            } catch (UniqueConstraintViolationException) {
                // The same buyer, twice at once: the other request made it.
                $conversation = Conversation::query()->where('listing_id', $ad->listingId)->where('buyer_id', $buyerId)->firstOrFail();
            }
        } else {
            $this->ensureOpen($conversation);
            $this->limits->hit('chat_messages', $request);
        }
        $this->add($conversation, $buyerId, $text, $key);

        return $conversation;
    }

    /**
     * The message is new when `wasRecentlyCreated`; with a `key` sent before, it is the message
     * stored then.
     *
     * @throws ApiException not_found (not one of its members), blocked_by_you (409), conversation_closed (409), member_unavailable (409), message_empty (422)
     * @throws TooManyAttempts chat_messages
     */
    public function send(Conversation $conversation, int $senderId, string $body, Request $request, ?string $key = null): Message
    {
        if (! $conversation->hasMember($senderId)) {
            throw new ApiException('not_found', 'errors.not_found', 404);
        }
        if ($key !== null && ($earlier = self::sentBefore($conversation, $senderId, $key)) !== null) {
            return $earlier;
        }
        $text = self::text($body);
        Blocks::ensureNone($senderId, $conversation->otherThan($senderId));
        $this->ensureOpen($conversation);
        $this->reachable($conversation->otherThan($senderId));
        $this->limits->hit('chat_messages', $request);

        return $this->add($conversation, $senderId, $text, $key);
    }

    /**
     * The member's app has received the other side's messages in these conversations (their
     * inbox, or the conversation itself, K-4-02): they are delivered. Each sender whose messages
     * were waiting hears of it, and theirs then say "Delivered".
     *
     * Only a conversation with something unread for the member can hold an undelivered message
     * (reading delivers), so the others are not looked at.
     *
     * @param  list<Conversation>  $conversations
     */
    public function markDelivered(array $conversations, int $memberId): void
    {
        $unread = array_values(array_filter($conversations, static fn (Conversation $c): bool => $c->hasMember($memberId) && $c->unreadFor($memberId) > 0));
        if ($unread === []) {
            return;
        }
        $waiting = Message::query()
            ->whereIn('conversation_id', array_map(static fn (Conversation $c): int => $c->id, $unread))
            ->where('sender_id', '!=', $memberId)->whereNull('delivered_at')
            ->distinct()->pluck('conversation_id')->map(static fn (mixed $id): int => (int) $id)->all();
        if ($waiting === []) {
            return;
        }
        Message::query()->whereIn('conversation_id', $waiting)->where('sender_id', '!=', $memberId)->whereNull('delivered_at')->update(['delivered_at' => now()]);

        foreach ($unread as $conversation) {
            if (in_array($conversation->id, $waiting, true)) {
                broadcast(new ConversationChanged($conversation->public_id, 'delivered', [$conversation->otherThan($memberId)]));
            }
        }
    }

    /**
     * The member has seen the conversation: the other side's messages are read (and delivered),
     * and their count is 0. When anything was unread, both sides hear of it (the other's messages
     * now say "Seen"), and ConversationRead is announced.
     */
    public function markRead(Conversation $conversation, int $memberId): void
    {
        if (! $conversation->hasMember($memberId)) {
            return;
        }
        $seen = DB::transaction(static function () use ($conversation, $memberId): int {
            $theirs = static fn () => Message::query()->where('conversation_id', $conversation->id)->where('sender_id', '!=', $memberId);
            $theirs()->whereNull('delivered_at')->update(['delivered_at' => now()]);
            $seen = $theirs()->whereNull('read_at')->update(['read_at' => now()]);
            $conversation->forceFill([$memberId === $conversation->buyer_id ? 'buyer_unread' : 'seller_unread' => 0])->save();

            return $seen;
        });
        if ($seen > 0) {
            event(new ConversationRead($conversation->public_id, $memberId));
            broadcast(new ConversationChanged($conversation->public_id, 'read', [$memberId, $conversation->otherThan($memberId)]));
        }
    }

    private function add(Conversation $conversation, int $senderId, string $text, ?string $key): Message
    {
        $warnings = $this->safety->detect($text);
        try {
            $message = DB::transaction(static function () use ($conversation, $senderId, $text, $key, $warnings): Message {
                $message = Message::query()->create([
                    'conversation_id' => $conversation->id,
                    'sender_id' => $senderId,
                    'client_key' => $key,
                    'kind' => Message::TEXT,
                    'body' => $text,
                    'text_script' => Text::script($text)->value,
                    'meta' => $warnings === [] ? null : ['warnings' => $warnings],
                    'created_at' => now(),
                ]);
                $unread = $senderId === $conversation->buyer_id ? 'seller_unread' : 'buyer_unread';
                Conversation::query()->whereKey($conversation->id)->update(['last_message_at' => $message->created_at, 'updated_at' => now(), $unread => DB::raw("{$unread} + 1")]);
                if ($senderId === $conversation->seller_id) {
                    // The seller's first answer, for how they answer buyers (K-4-09).
                    Conversation::query()->whereKey($conversation->id)->whereNull('first_reply_at')->update(['first_reply_at' => $message->created_at]);
                }

                return $message;
            });
        } catch (UniqueConstraintViolationException $e) {
            // The same message twice at once (sent again while the first try was on its way): the
            // other request stored it, and announced it.
            return ($key === null ? null : self::sentBefore($conversation, $senderId, $key)) ?? throw $e;
        }
        $conversation->refresh();
        $recipientId = $conversation->otherThan($senderId);
        event(new MessageSent($conversation->public_id, $message->public_id, $senderId, $recipientId));
        broadcast(new ConversationChanged($conversation->public_id, 'message', [$senderId, $recipientId]));

        return $message;
    }

    /** The message this member sent with this key before, if any. */
    private static function sentBefore(Conversation $conversation, int $senderId, string $key): ?Message
    {
        return Message::query()->where('conversation_id', $conversation->id)->where('sender_id', $senderId)->where('client_key', $key)->first();
    }

    /** @throws ApiException message_empty */
    private static function text(string $body): string
    {
        $text = Text::normalize($body);
        if ($text === '') {
            throw new ApiException('message_empty', 'messaging::errors.message_empty', 422, ['body' => [(string) __('messaging::errors.message_empty')]]);
        }
        if (Text::length($text) > (int) config('chat.message_max')) {
            throw new ApiException('message_too_long', 'messaging::errors.message_too_long', 422, ['body' => [(string) __('messaging::errors.message_too_long', ['max' => (int) config('chat.message_max')])]], ['max' => (int) config('chat.message_max')]);
        }

        return $text;
    }

    /** @throws ApiException conversation_closed */
    private function ensureOpen(Conversation $conversation): void
    {
        if ($conversation->status !== Conversation::OPEN) {
            throw new ApiException('conversation_closed', 'messaging::errors.conversation_closed', 409);
        }
    }

    /** An account younger than `chat.new_member_days` (K-4-07): its new conversations count against `first_messages_new`. */
    private function isNew(int $memberId): bool
    {
        return $this->members->find($memberId)?->joinedWithin((int) config('chat.new_member_days')) ?? true;
    }

    /** @throws ApiException member_unavailable */
    private function reachable(int $memberId): void
    {
        if (! ($this->members->find($memberId)?->isActive() ?? false)) {
            throw new ApiException('member_unavailable', 'messaging::errors.member_unavailable', 409);
        }
    }
}
