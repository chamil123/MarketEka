<?php

declare(strict_types=1);

namespace App\Modules\Messaging\Actions;

use App\Modules\Identity\Contracts\Members;
use App\Modules\Listings\Contracts\AdCards;
use App\Modules\Listings\Contracts\AdContacts;
use App\Modules\Listings\Contracts\AdStat;
use App\Modules\Listings\Contracts\AdStats;
use App\Modules\Messaging\Broadcasting\ConversationChanged;
use App\Modules\Messaging\Events\ConversationRead;
use App\Modules\Messaging\Events\MessageSent;
use App\Modules\Messaging\Models\Conversation;
use App\Modules\Messaging\Models\Message;
use App\Shared\Http\ApiException;
use App\Shared\I18n\Locale;
use App\Shared\I18n\Text;
use App\Shared\Limits\Limits;
use App\Shared\Limits\TooManyAttempts;
use App\Shared\Media\ImageProcessor;
use App\Shared\Media\ImageRejected;
use App\Shared\Media\ImageRules;
use App\Shared\Media\MemoryLimit;
use App\Shared\Money\Money;
use App\Shared\Teams\TeamAccess;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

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
 *   - About an ad of a verified business's team (K-5-04), the conversation records the business
 *     when it starts. The team members TeamAccess lets answer it then read and write as the
 *     seller's side (ConversationAccess): their messages count as the seller's answers, the
 *     side's unread count is shared, and a block is the seller's. Each message keeps who wrote it.
 */
final class Chat
{
    public function __construct(
        private readonly AdContacts $ads,
        private readonly Members $members,
        private readonly Limits $limits,
        private readonly SafetyWarnings $safety,
        private readonly AdStats $stats,
        private readonly ConversationAccess $access,
        private readonly TeamAccess $teams,
        private readonly ImageProcessor $images,
        private readonly ChatImages $files,
        private readonly AdCards $cards,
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
                $conversation = Conversation::query()->create([
                    'listing_id' => $ad->listingId, 'buyer_id' => $buyerId, 'seller_id' => $ad->sellerId, 'status' => Conversation::OPEN,
                    // The business whose team answers it (K-5-04), if the seller sells for one now.
                    'business_id' => $this->teams->businessFor($ad->sellerId),
                ]);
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
     * A team member writes for the seller's side (K-5-04): a block between the seller and the buyer
     * stops them as it stops the seller.
     *
     * @throws ApiException not_found (not one who may write in it), blocked_by_you (409), conversation_closed (409), member_unavailable (409), message_empty (422)
     * @throws TooManyAttempts chat_messages
     */
    public function send(Conversation $conversation, int $senderId, string $body, Request $request, ?string $key = null): Message
    {
        if (! $this->access->allows($conversation, $senderId)) {
            throw new ApiException('not_found', 'errors.not_found', 404);
        }
        if ($key !== null && ($earlier = self::sentBefore($conversation, $senderId, $key)) !== null) {
            return $earlier;
        }
        $text = self::text($body);
        Blocks::ensureNone($conversation->partyOf($senderId), $conversation->otherThan($senderId));
        $this->ensureOpen($conversation);
        $this->reachable($conversation->otherThan($senderId));
        $this->limits->hit('chat_messages', $request);

        return $this->add($conversation, $senderId, $text, $key);
    }

    /**
     * Sends a photo in a conversation (K-5-12, MSG-06). The photo is cleaned like an ad's photo
     * (no metadata, no location) before it is kept, on a private disk; the upload itself is never
     * kept. Only after the other side has written in the conversation [A]: nobody gets a photo
     * from someone they never answered. A photo from the buyer's side sets off the receipt
     * warning for the seller (the policy pack's `receipt_image`), whatever it shows.
     *
     * @throws ApiException not_found, blocked_by_you (409), conversation_closed (409), member_unavailable (409), image_too_early (409), photo_rejected (422)
     * @throws TooManyAttempts chat_images
     */
    public function sendImage(Conversation $conversation, int $senderId, string $bytes, Request $request, ?string $key = null): Message
    {
        if (! $this->access->allows($conversation, $senderId)) {
            throw new ApiException('not_found', 'errors.not_found', 404);
        }
        if ($key !== null && ($earlier = self::sentBefore($conversation, $senderId, $key)) !== null) {
            return $earlier;
        }
        Blocks::ensureNone($conversation->partyOf($senderId), $conversation->otherThan($senderId));
        $this->ensureOpen($conversation);
        $this->reachable($conversation->otherThan($senderId));
        if (! $conversation->fromOtherSide(Message::query()->where('conversation_id', $conversation->id), $senderId)->exists()) {
            throw new ApiException('image_too_early', 'messaging::errors.image_too_early', 409);
        }
        $this->limits->hit('chat_images', $request);

        MemoryLimit::atLeast((string) config('media.photos.memory_limit', ''));
        try {
            if (strlen($bytes) > (int) config('chat.images.max_bytes')) {
                throw ImageRejected::because(ImageRejected::TOO_LARGE);
            }
            $clean = $this->images->process($bytes, ImageRules::fromConfig((array) config('media.photos', [])));
        } catch (ImageRejected $e) {
            $message = (string) __('messaging::errors.photo_rejected.'.$e->reason);
            throw new ApiException('photo_rejected', 'messaging::errors.photo_rejected.'.$e->reason, 422, ['photo' => [$message]]);
        }

        $publicId = (string) Str::ulid();
        $image = $this->files->store($conversation, $publicId, $clean);
        $warnings = $conversation->isBuyer($senderId) ? $this->safety->forImage() : [];
        try {
            return $this->add($conversation, $senderId, '', $key, Message::IMAGE, ['image' => $image], $warnings, $publicId);
        } catch (\Throwable $e) {
            $this->files->delete($conversation, $publicId);
            throw $e;
        }
    }

    /**
     * Offers a price for the ad (K-5-13, BUY-04), in whole rupees: the buyer's offer, or the
     * seller's own price back. A structured message, not a payment: nothing is held, charged or
     * owed (BR14), and the ad's price does not change. One offer is open at a time in a
     * conversation: a new one from either side replaces it [A]. Only while the ad is on the site.
     *
     * @throws ApiException not_found, blocked_by_you (409), conversation_closed (409), member_unavailable (409), offer_ad_ended (409), offer_invalid (422)
     * @throws TooManyAttempts chat_offers
     */
    public function offer(Conversation $conversation, int $senderId, int $amount, Request $request, ?string $key = null): Message
    {
        if (! $this->access->allows($conversation, $senderId)) {
            throw new ApiException('not_found', 'errors.not_found', 404);
        }
        if ($key !== null && ($earlier = self::sentBefore($conversation, $senderId, $key)) !== null) {
            return $earlier;
        }
        Blocks::ensureNone($conversation->partyOf($senderId), $conversation->otherThan($senderId));
        $this->ensureOpen($conversation);
        $this->reachable($conversation->otherThan($senderId));
        $card = $this->cards->ofListings([$conversation->listing_id], Locale::English)[$conversation->listing_id] ?? null;
        if ($card === null || ! $card->available) {
            throw new ApiException('offer_ad_ended', 'messaging::errors.offer_ad_ended', 409);
        }
        $max = (int) config('chat.offers.max');
        if ($amount < 1 || $amount > $max) {
            $params = ['max' => number_format($max)];
            throw new ApiException('offer_invalid', 'messaging::errors.offer_invalid', 422, ['amount' => [(string) __('messaging::errors.offer_invalid', $params)]], $params);
        }
        $this->limits->hit('chat_offers', $request);

        $money = Money::ofMajor($amount, $card->currency);
        foreach (Message::query()->where('conversation_id', $conversation->id)->where('kind', Message::OFFER)->where('meta->offer->status', 'open')->get() as $open) {
            $open->meta = [...($open->meta ?? []), 'offer' => [...(array) ($open->meta['offer'] ?? []), 'status' => 'replaced']];
            $open->save();
        }

        return $this->add($conversation, $senderId, '', $key, Message::OFFER, ['offer' => ['amount_minor' => $money->amountMinor, 'currency' => $card->currency, 'status' => 'open']], []);
    }

    /**
     * Accepts or declines the other side's open offer (K-5-13). The offer then says so, and the
     * answer is a message of its own, so the one who offered hears of it like any message.
     * Accepting is the two members' agreement, nothing more: no payment, no change to the ad.
     *
     * @throws ApiException not_found, blocked_by_you (409), conversation_closed (409), member_unavailable (409), offer_own (409), offer_closed (409)
     * @throws TooManyAttempts chat_messages
     */
    public function answerOffer(Conversation $conversation, int $memberId, string $offerId, bool $accept, Request $request): Message
    {
        if (! $this->access->allows($conversation, $memberId)) {
            throw new ApiException('not_found', 'errors.not_found', 404);
        }
        Blocks::ensureNone($conversation->partyOf($memberId), $conversation->otherThan($memberId));
        $this->ensureOpen($conversation);
        $this->reachable($conversation->otherThan($memberId));
        $this->limits->hit('chat_messages', $request);

        $status = $accept ? 'accepted' : 'declined';
        $offer = DB::transaction(static function () use ($conversation, $memberId, $offerId, $status): array {
            $message = Message::query()->where('conversation_id', $conversation->id)->where('public_id', $offerId)->where('kind', Message::OFFER)->lockForUpdate()->first()
                ?? throw new ApiException('not_found', 'errors.not_found', 404);
            if ($conversation->isBuyer($message->sender_id) === $conversation->isBuyer($memberId)) {
                throw new ApiException('offer_own', 'messaging::errors.offer_own', 409);
            }
            $offer = (array) ($message->meta['offer'] ?? []);
            if (($offer['status'] ?? null) !== 'open') {
                throw new ApiException('offer_closed', 'messaging::errors.offer_closed', 409);
            }
            $message->meta = [...($message->meta ?? []), 'offer' => [...$offer, 'status' => $status, 'answered_at' => now()->toIso8601ZuluString()]];
            $message->save();

            return $offer;
        });

        return $this->add($conversation, $memberId, '', null, Message::OFFER_ANSWER, [
            'answer' => ['offer' => $offerId, 'status' => $status, 'amount_minor' => (int) ($offer['amount_minor'] ?? 0), 'currency' => (string) ($offer['currency'] ?? 'LKR')],
        ], []);
    }

    /**
     * The member's app has received the other side's messages in these conversations (their
     * inbox, or the conversation itself, K-4-02): they are delivered. Each sender whose messages
     * were waiting hears of it, and theirs then say "Delivered".
     *
     * Only a conversation with something unread for the member can hold an undelivered message
     * (reading delivers), so the others are not looked at. The conversations are ones the member
     * may read (the caller checked): on the seller's side of a business's conversation, the
     * buyer's messages are delivered to the whole team (K-5-04).
     *
     * @param  list<Conversation>  $conversations
     */
    public function markDelivered(array $conversations, int $memberId): void
    {
        foreach ($conversations as $conversation) {
            if ($conversation->unreadFor($memberId) === 0) {
                continue;
            }
            $delivered = $conversation->fromOtherSide(Message::query()->where('conversation_id', $conversation->id), $memberId)
                ->whereNull('delivered_at')->update(['delivered_at' => now()]);
            if ($delivered > 0) {
                broadcast(new ConversationChanged($conversation->public_id, 'delivered', $this->otherSide($conversation, $memberId)));
            }
        }
    }

    /**
     * The member has seen the conversation: the other side's messages are read (and delivered),
     * and their side's count is 0 (shared by a business's team, K-5-04). When anything was unread,
     * everyone in it hears of it (the other's messages now say "Seen"), and ConversationRead is
     * announced. The conversation is one the member may read (the caller checked).
     */
    public function markRead(Conversation $conversation, int $memberId): void
    {
        $seen = DB::transaction(static function () use ($conversation, $memberId): int {
            $theirs = static fn () => $conversation->fromOtherSide(Message::query()->where('conversation_id', $conversation->id), $memberId);
            $theirs()->whereNull('delivered_at')->update(['delivered_at' => now()]);
            $seen = $theirs()->whereNull('read_at')->update(['read_at' => now()]);
            $conversation->forceFill([$conversation->isBuyer($memberId) ? 'buyer_unread' : 'seller_unread' => 0])->save();

            return $seen;
        });
        if ($seen > 0) {
            event(new ConversationRead($conversation->public_id, $memberId, $conversation->buyer_id));
            broadcast(new ConversationChanged($conversation->public_id, 'read', [$memberId, ...$this->access->audience($conversation)]));
        }
    }

    /**
     * @param  array<string, mixed>  $meta  what the message records besides its words (a photo's sizes)
     * @param  list<string>|null  $warnings  the warnings it sets off; null: read them from its words
     */
    private function add(Conversation $conversation, int $senderId, string $text, ?string $key, string $kind = Message::TEXT, array $meta = [], ?array $warnings = null, ?string $publicId = null): Message
    {
        $warnings ??= $this->safety->detect($text);
        if ($warnings !== []) {
            $meta['warnings'] = $warnings;
        }
        try {
            $message = DB::transaction(static function () use ($conversation, $senderId, $text, $key, $kind, $meta, $publicId): Message {
                $message = Message::query()->create([
                    ...($publicId === null ? [] : ['public_id' => $publicId]),
                    'conversation_id' => $conversation->id,
                    'sender_id' => $senderId,
                    'client_key' => $key,
                    'kind' => $kind,
                    'body' => $text,
                    'text_script' => $text === '' ? null : Text::script($text)->value,
                    'meta' => $meta === [] ? null : $meta,
                    'created_at' => now(),
                ]);
                $unread = $conversation->isBuyer($senderId) ? 'seller_unread' : 'buyer_unread';
                Conversation::query()->whereKey($conversation->id)->update(['last_message_at' => $message->created_at, 'updated_at' => now(), $unread => DB::raw("{$unread} + 1")]);
                if (! $conversation->isBuyer($senderId)) {
                    // The seller's first answer, for how they answer buyers (K-4-09); a team member's
                    // answer is the business's, so the seller's (K-5-04).
                    Conversation::query()->whereKey($conversation->id)->whereNull('first_reply_at')->update(['first_reply_at' => $message->created_at]);
                }

                return $message;
            });
        } catch (UniqueConstraintViolationException $e) {
            // The same message twice at once (sent again while the first try was on its way): the
            // other request stored it, and announced it.
            $stored = ($key === null ? null : self::sentBefore($conversation, $senderId, $key)) ?? throw $e;
            if ($publicId !== null && $stored->public_id !== $publicId) {
                // This try's photo was kept before the other request won: it has no message.
                $this->files->delete($conversation, $publicId);
            }

            return $stored;
        }
        $conversation->refresh();
        $recipientId = $conversation->otherThan($senderId);
        event(new MessageSent($conversation->public_id, $message->public_id, $senderId, $recipientId, $message->created_at));
        broadcast(new ConversationChanged($conversation->public_id, 'message', [$senderId, ...$this->access->audience($conversation)]));

        return $message;
    }

    /**
     * Who is on the other side from the member: the buyer, or the seller and the team members who
     * may answer for them (K-5-04).
     *
     * @return list<int>
     */
    private function otherSide(Conversation $conversation, int $memberId): array
    {
        if (! $conversation->isBuyer($memberId)) {
            return [$conversation->buyer_id];
        }

        return array_values(array_diff($this->access->audience($conversation), [$conversation->buyer_id]));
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
