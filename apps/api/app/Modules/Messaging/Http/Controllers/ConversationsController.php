<?php

declare(strict_types=1);

namespace App\Modules\Messaging\Http\Controllers;

use App\Modules\Catalogue\Contracts\SafetyNotices;
use App\Modules\Identity\Contracts\Members;
use App\Modules\Identity\Contracts\TrustFacts;
use App\Modules\Listings\Contracts\AdCards;
use App\Modules\Messaging\Actions\Blocks;
use App\Modules\Messaging\Actions\Chat;
use App\Modules\Messaging\Actions\ChatImages;
use App\Modules\Messaging\Actions\ConversationAccess;
use App\Modules\Messaging\Actions\SafetyWarnings;
use App\Modules\Messaging\Contracts\UnreadMessages;
use App\Modules\Messaging\Http\Resources\ConversationResource;
use App\Modules\Messaging\Http\Resources\MessageResource;
use App\Modules\Messaging\Models\Conversation;
use App\Modules\Messaging\Models\Message;
use App\Shared\Http\ApiException;
use App\Shared\I18n\Locale;
use App\Shared\Limits\TooManyAttempts;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;

final class ConversationsController
{
    public function __construct(
        private readonly Chat $chat,
        private readonly AdCards $cards,
        private readonly Members $members,
        private readonly UnreadMessages $unread,
        private readonly SafetyWarnings $safety,
        private readonly Blocks $blocks,
        private readonly TrustFacts $trust,
        private readonly SafetyNotices $notices,
        private readonly ConversationAccess $access,
    ) {}

    /**
     * The member's conversations, the latest first.
     *
     * `box`: all (default), buying (about others' ads), selling (about the member's own, and, in a
     * business's team, the business's conversations they may answer, K-5-04), or unread. Each with
     * the other person, the ad as it is now, the last message and how many the member has not read.
     * `unread` is the member's unread messages in all their conversations. The other side's
     * messages in the conversations listed are delivered: their senders see "Delivered".
     */
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'box' => ['sometimes', 'string', Rule::in(['all', 'buying', 'selling', 'unread'])],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);
        $me = self::me($request);
        $scope = $this->access->scopeOf($me);
        $box = (string) ($data['box'] ?? 'all');
        $list = match ($box) {
            'buying' => Conversation::query()->where('buyer_id', $me),
            'selling' => ConversationAccess::sellerSide(Conversation::query(), $me, $scope),
            'unread' => Conversation::query()->where(static fn (Builder $q) => $q
                ->where(static fn (Builder $q) => $q->where('buyer_id', $me)->where('buyer_unread', '>', 0))
                ->orWhere(static fn (Builder $q) => ConversationAccess::sellerSide($q, $me, $scope)->where('seller_unread', '>', 0))),
            default => ConversationAccess::visible(Conversation::query(), $me, $scope),
        };
        $list = $list->orderByDesc('last_message_at')->orderByDesc('id')
            ->paginate((int) config('chat.conversations_per_page'), page: (int) ($data['page'] ?? 1));

        /** @var list<Conversation> $conversations */
        $conversations = $list->items();
        // The member's app now has these conversations' messages (K-4-02).
        $this->chat->markDelivered($conversations, $me);
        $unread = $this->unread->count($me);

        return response()->json([
            'data' => ConversationResource::collection($this->rows($conversations, $me)),
            'meta' => [
                'page' => (int) $list->currentPage(),
                'last_page' => (int) $list->lastPage(),
                // The member's unread messages, in all their conversations.
                'unread' => $unread,
            ],
        ]);
    }

    /**
     * Writes to the seller of a live ad: starts the conversation about it, or continues it.
     *
     * Not about the member's own ad. The answer is the conversation's id. A new conversation
     * counts against the `first_messages` limit (`first_messages_new` for an account younger than
     * `chat.new_member_days`), a message in one already started against `chat_messages`. Sent
     * again with the same `client_key`, the message is stored once. Not while either side has
     * blocked the other.
     *
     * @throws ApiException not_found, own_ad, blocked_by_you, member_unavailable, message_empty, message_too_long, conversation_closed
     * @throws TooManyAttempts first_messages, first_messages_new, chat_messages
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            // The ad's public id.
            'ad' => ['required', 'string', 'size:26'],
            // The first message, in any script.
            'body' => ['required', 'string', 'max:8000'],
            // The sending device's own key for this message (16 to 64 letters, digits, - and _).
            // After a lost answer, send it again with the same key: it is stored once.
            'client_key' => ['sometimes', 'string', 'regex:/^[0-9A-Za-z_-]{16,64}$/'],
        ]);
        $conversation = $this->chat->start(self::me($request), (string) $data['ad'], (string) $data['body'], $request, isset($data['client_key']) ? (string) $data['client_key'] : null);

        return response()->json(['data' => ['id' => (string) $conversation->public_id]], 201);
    }

    /**
     * One conversation: the other person, the ad, and a page of messages, oldest first.
     *
     * The latest page; `before` (a message id) gives the page before it, `after` the messages
     * since it (for a screen that is open). `has_more`: older messages exist. The other side's
     * messages are now delivered: their sender sees "Delivered". Each message carries the safety
     * warnings meant for the member (K-4-05); `safety` is the line for the top of the conversation.
     * A member of a business's team who may answer it (K-5-04) reads it as the seller's side.
     *
     * @throws ApiException not_found
     */
    public function show(Request $request, string $id): JsonResponse
    {
        $data = $request->validate([
            'before' => ['sometimes', 'string', 'size:26'],
            'after' => ['sometimes', 'string', 'size:26'],
        ]);
        $me = self::me($request);
        $conversation = $this->conversation($id, $me);
        $this->chat->markDelivered([$conversation], $me);
        $per = (int) config('chat.messages_per_page');

        $query = Message::query()->where('conversation_id', $conversation->id);
        if (isset($data['after'])) {
            $query->where('id', '>', self::internalId($conversation, (string) $data['after']))->orderBy('id');
            $messages = $query->limit($per)->get();
            $hasMore = false;
        } else {
            if (isset($data['before'])) {
                $query->where('id', '<', self::internalId($conversation, (string) $data['before']));
            }
            $page = $query->orderByDesc('id')->limit($per + 1)->get();
            $hasMore = $page->count() > $per;
            $messages = $page->take($per)->reverse()->values();
        }

        $row = $this->rows([$conversation], $me)[0];
        $names = $this->colleagues($conversation, $me, $messages->pluck('sender_id')->map(static fn (mixed $id): int => (int) $id)->unique()->values()->all());
        $categoryId = $row['ad']?->categoryId;
        $notice = $categoryId === null ? null : $this->notices->forCategory($categoryId, Locale::current());

        return response()->json([
            'data' => [
                ...(new ConversationResource($row))->toArray($request),
                // Older messages than these exist.
                'has_more' => $hasMore,
                // The safety line for the top of the conversation (the policy pack's first-contact warning), in the request's language; null when there is none.
                'safety' => $this->safety->opening(Locale::current()),
                /** @var array{key: string, title: string, short: string}|null The safety advice for the ad's category (K-4-10), its page in the safety centre being /safety/{key}; null when the category has none. */
                'safety_notice' => $notice === null ? null : ['key' => $notice['key'], 'title' => $notice['title'], 'short' => $notice['short']],
                'messages' => MessageResource::collection($messages->map(fn (Message $m): array => $this->messageRow($m, $conversation, $me, $names))->all()),
            ],
        ]);
    }

    /**
     * Writes a message in a conversation.
     *
     * 201 with the new message. Sent again with the same `client_key` (after a lost answer), it
     * is stored once: 200 with the message stored the first time.
     *
     * @throws ApiException not_found, blocked_by_you, conversation_closed, member_unavailable, message_empty, message_too_long
     * @throws TooManyAttempts chat_messages
     */
    public function send(Request $request, string $id): JsonResponse
    {
        $data = $request->validate([
            // The message, in any script.
            'body' => ['required', 'string', 'max:8000'],
            // The sending device's own key for this message (16 to 64 letters, digits, - and _).
            // After a lost answer, send it again with the same key: it is stored once.
            'client_key' => ['sometimes', 'string', 'regex:/^[0-9A-Za-z_-]{16,64}$/'],
        ]);
        $me = self::me($request);
        $conversation = $this->conversation($id, $me);
        $message = $this->chat->send($conversation, $me, (string) $data['body'], $request, isset($data['client_key']) ? (string) $data['client_key'] : null);

        $resource = new MessageResource($this->messageRow($message, $conversation, $me));
        if (! $message->wasRecentlyCreated) {
            return $resource->response();
        }

        return $resource->response()->setStatusCode(201);
    }

    /**
     * Sends a photo in a conversation (K-5-12, MSG-06), while `chat_images` is on: multipart, one
     * `photo` (JPEG, PNG or WebP). It is cleaned of metadata and location before it is kept, and
     * only the people in the conversation can open it. Allowed once the other side has written.
     * A photo from the buyer shows the seller the warning that payment slips can be faked.
     *
     * 201 with the new message (`kind` image). Sent again with the same `client_key`, it is
     * stored once: 200 with the message stored the first time.
     *
     * @throws ApiException not_found, blocked_by_you, conversation_closed, member_unavailable, image_too_early (409), photo_rejected (422)
     * @throws TooManyAttempts chat_images
     */
    public function sendImage(Request $request, string $id): JsonResponse
    {
        $kilobytes = (int) floor((int) config('chat.images.max_bytes') / 1024);
        $data = $request->validate([
            'photo' => ['required', 'file', "max:{$kilobytes}"],
            // As for a message: the sending device's own key, so a photo sent again is stored once.
            'client_key' => ['sometimes', 'string', 'regex:/^[0-9A-Za-z_-]{16,64}$/'],
        ]);
        $me = self::me($request);
        $conversation = $this->conversation($id, $me);
        $file = $data['photo'];
        $bytes = $file instanceof UploadedFile ? (string) file_get_contents($file->getRealPath()) : '';
        $message = $this->chat->sendImage($conversation, $me, $bytes, $request, isset($data['client_key']) ? (string) $data['client_key'] : null);

        $resource = new MessageResource($this->messageRow($message, $conversation, $me));

        return $message->wasRecentlyCreated ? $resource->response()->setStatusCode(201) : $resource->response();
    }

    /**
     * Offers a price for the ad in a conversation (K-5-13, BUY-04), while `chat_offers` is on: the
     * buyer's offer, or the seller's own price back. Not a payment: nothing is charged or held, and
     * the ad's price stays. A new offer replaces the one still open.
     *
     * 201 with the new message (`kind` offer). Sent again with the same `client_key`: 200 with
     * the message stored the first time.
     *
     * @throws ApiException not_found, blocked_by_you, conversation_closed, member_unavailable, offer_ad_ended (409), offer_invalid (422)
     * @throws TooManyAttempts chat_offers
     */
    public function offer(Request $request, string $id): JsonResponse
    {
        $data = $request->validate([
            // Whole rupees.
            'amount' => ['required', 'integer', 'min:1'],
            // As for a message: the sending device's own key, so an offer sent again is stored once.
            'client_key' => ['sometimes', 'string', 'regex:/^[0-9A-Za-z_-]{16,64}$/'],
        ]);
        $me = self::me($request);
        $conversation = $this->conversation($id, $me);
        $message = $this->chat->offer($conversation, $me, (int) $data['amount'], $request, isset($data['client_key']) ? (string) $data['client_key'] : null);

        $resource = new MessageResource($this->messageRow($message, $conversation, $me));

        return $message->wasRecentlyCreated ? $resource->response()->setStatusCode(201) : $resource->response();
    }

    /**
     * Accepts the other side's open offer (K-5-13). 201 with the answer (`kind` offer_answer).
     * An agreement between the two members only: no payment is taken and the ad does not change.
     *
     * @throws ApiException not_found, blocked_by_you, conversation_closed, member_unavailable, offer_own (409), offer_closed (409)
     * @throws TooManyAttempts chat_messages
     */
    public function acceptOffer(Request $request, string $id, string $message): JsonResponse
    {
        return $this->answerOffer($request, $id, $message, true);
    }

    /**
     * Declines the other side's open offer (K-5-13). 201 with the answer (`kind` offer_answer).
     *
     * @throws ApiException not_found, blocked_by_you, conversation_closed, member_unavailable, offer_own (409), offer_closed (409)
     * @throws TooManyAttempts chat_messages
     */
    public function declineOffer(Request $request, string $id, string $message): JsonResponse
    {
        return $this->answerOffer($request, $id, $message, false);
    }

    private function answerOffer(Request $request, string $id, string $offer, bool $accept): JsonResponse
    {
        $me = self::me($request);
        $conversation = $this->conversation($id, $me);
        $answer = $this->chat->answerOffer($conversation, $me, $offer, $accept, $request);

        return (new MessageResource($this->messageRow($answer, $conversation, $me)))->response()->setStatusCode(201);
    }

    /**
     * A photo sent in the conversation (K-5-12), as WebP: `size=thumb` for the small one shown in
     * the conversation, anything else for the one that fills a screen. For the people in the
     * conversation only; never cached by anything shared.
     *
     * @throws ApiException not_found
     */
    public function image(Request $request, string $id, string $message, ChatImages $images): Response
    {
        $me = self::me($request);
        $conversation = $this->conversation($id, $me);
        $found = Message::query()->where('conversation_id', $conversation->id)->where('public_id', $message)->first();
        $bytes = $found === null ? null : $images->bytes($conversation, $found, $request->query('size') === ChatImages::THUMB ? ChatImages::THUMB : ChatImages::FULL);
        if ($bytes === null) {
            throw new ApiException('not_found', 'errors.not_found', 404);
        }

        return response($bytes, 200, [
            'Content-Type' => 'image/webp',
            'Cache-Control' => 'private, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Disposition' => 'inline',
        ]);
    }

    /**
     * The member has seen the conversation: the other person's messages are read.
     *
     * @throws ApiException not_found
     */
    public function read(Request $request, string $id): Response
    {
        $me = self::me($request);
        $this->chat->markRead($this->conversation($id, $me), $me);

        return response()->noContent();
    }

    /**
     * Blocks the other person (K-4-07): neither of them can write to the other, in this or any
     * conversation, until the member unblocks them. The other person is not told; to them the
     * member can no longer be reached. Blocking again changes nothing.
     *
     * @throws ApiException not_found
     */
    public function block(Request $request, string $id): Response
    {
        $me = self::me($request);
        $this->blocks->block($this->conversation($id, $me), $me);

        return response()->noContent();
    }

    /**
     * Unblocks the other person (K-4-07): their conversations open again, unless they have
     * blocked the member too.
     *
     * @throws ApiException not_found
     */
    public function unblock(Request $request, string $id): Response
    {
        $me = self::me($request);
        $this->blocks->unblock($this->conversation($id, $me), $me);

        return response()->noContent();
    }

    /**
     * What the inbox and the conversation show of each: the other person and the ad as they are
     * now, and the last message.
     *
     * @param  list<Conversation>  $conversations
     * @return list<array<string, mixed>>
     */
    private function rows(array $conversations, int $me): array
    {
        $locale = Locale::current();
        $cards = $this->cards->ofListings(array_values(array_unique(array_map(static fn (Conversation $c): int => $c->listing_id, $conversations))), $locale);
        $lastIds = Message::query()->whereIn('conversation_id', array_map(static fn (Conversation $c): int => $c->id, $conversations))
            ->groupBy('conversation_id')->selectRaw('MAX(id) AS id')->pluck('id')->all();
        $last = Message::query()->whereIn('id', $lastIds)->get()->keyBy('conversation_id');
        $others = array_values(array_unique(array_map(static fn (Conversation $c): int => $c->otherThan($me), $conversations)));
        // A block is the seller's on the seller's side of a business's conversation (K-5-04).
        $blocked = [];
        foreach ($conversations as $conversation) {
            $party = $conversation->partyOf($me);
            $blocked[$party] ??= Blocks::blockedBy($party, $others);
        }
        // The business's name (K-5-04), for the team members who answer its conversations: the
        // seller's verified business, as the buyer is shown it.
        $sellers = array_values(array_unique(array_map(static fn (Conversation $c): int => $c->seller_id, array_filter($conversations, static fn (Conversation $c): bool => $c->business_id !== null && ! $c->isBuyer($me)))));
        $facts = $this->trust->of(array_values(array_unique([...$others, ...$sellers])));

        $people = [];
        $rows = [];
        foreach ($conversations as $conversation) {
            $other = $conversation->otherThan($me);
            $people[$other] ??= $this->members->find($other);
            $team = $conversation->business_id !== null && ! $conversation->isBuyer($me);
            $rows[] = [
                'conversation' => $conversation,
                'me' => $me,
                'other' => $people[$other],
                'ad' => $cards[$conversation->listing_id] ?? null,
                'last' => $last->get($conversation->id),
                'blocked_by_me' => in_array($other, $blocked[$conversation->partyOf($me)], true),
                'facts' => $facts[$other] ?? null,
                'business' => $team ? ($facts[$conversation->seller_id] ?? null)?->verifiedBusiness : null,
            ];
        }

        return $rows;
    }

    /**
     * A message as the member sees it, with the safety warnings it set off that are meant for them.
     * On the seller's side of a business's conversation (K-5-04), a message a colleague wrote
     * carries their name for the team; the buyer never sees who in the team wrote.
     *
     * @param  array<int, string>  $names  colleagues' names by member id (colleagues())
     * @return array{message: Message, me: int, by_us: bool, author: string|null, warnings: list<array{key: string, text: string}>}
     */
    private function messageRow(Message $message, Conversation $conversation, int $me, array $names = []): array
    {
        $keys = array_values(array_filter((array) ($message->meta['warnings'] ?? []), is_string(...)));
        $byUs = $conversation->isBuyer($me) ? $message->sender_id === $me : ! $conversation->isBuyer($message->sender_id);
        $author = $conversation->business_id !== null && $byUs && $message->sender_id !== $me ? ($names[$message->sender_id] ?? '') : null;

        return [
            'message' => $message,
            'me' => $me,
            'by_us' => $byUs,
            'author' => $author,
            'warnings' => $this->safety->shown($keys, $conversation, $message->sender_id, $me, Locale::current()),
        ];
    }

    /**
     * The names of the colleagues who wrote for the seller's side of a business's conversation
     * (K-5-04), for a team member reading it: by member id, '' when one gave none.
     *
     * @param  list<int>  $senders
     * @return array<int, string>
     */
    private function colleagues(Conversation $conversation, int $me, array $senders): array
    {
        if ($conversation->business_id === null || $conversation->isBuyer($me)) {
            return [];
        }
        $names = [];
        foreach ($senders as $sender) {
            if ($sender !== $me && ! $conversation->isBuyer($sender)) {
                $names[$sender] = (string) $this->members->find($sender)?->displayName;
            }
        }

        return $names;
    }

    /** @throws ApiException not_found, for a conversation the member may not read */
    private function conversation(string $id, int $me): Conversation
    {
        $conversation = Conversation::query()->where('public_id', $id)->first();
        if ($conversation === null || ! $this->access->allows($conversation, $me)) {
            throw new ApiException('not_found', 'errors.not_found', 404);
        }

        return $conversation;
    }

    /** @throws ApiException not_found, for a message of another conversation */
    private static function internalId(Conversation $conversation, string $messageId): int
    {
        return (int) (Message::query()->where('conversation_id', $conversation->id)->where('public_id', $messageId)->value('id')
            ?? throw new ApiException('not_found', 'errors.not_found', 404));
    }

    private static function me(Request $request): int
    {
        return (int) $request->user()?->getAuthIdentifier();
    }
}
