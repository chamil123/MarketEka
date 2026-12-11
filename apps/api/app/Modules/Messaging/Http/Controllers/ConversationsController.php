<?php

declare(strict_types=1);

namespace App\Modules\Messaging\Http\Controllers;

use App\Modules\Catalogue\Contracts\SafetyNotices;
use App\Modules\Identity\Contracts\Members;
use App\Modules\Identity\Contracts\TrustFacts;
use App\Modules\Listings\Contracts\AdCards;
use App\Modules\Messaging\Actions\Blocks;
use App\Modules\Messaging\Actions\Chat;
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
    ) {}

    /**
     * The member's conversations, the latest first.
     *
     * `box`: all (default), buying (about others' ads), selling (about the member's own), or
     * unread. Each with the other person, the ad as it is now, the last message and how many the
     * member has not read. `unread` is the member's unread messages in all their conversations.
     * The other side's messages in the conversations listed are delivered: their senders see
     * "Delivered".
     */
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'box' => ['sometimes', 'string', Rule::in(['all', 'buying', 'selling', 'unread'])],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);
        $me = self::me($request);
        $mine = Conversation::query()->where(static fn (Builder $q) => $q->where('buyer_id', $me)->orWhere('seller_id', $me));
        $list = (clone $mine)
            ->when(($data['box'] ?? 'all') === 'buying', static fn (Builder $q) => $q->where('buyer_id', $me))
            ->when(($data['box'] ?? 'all') === 'selling', static fn (Builder $q) => $q->where('seller_id', $me))
            ->when(($data['box'] ?? 'all') === 'unread', static fn (Builder $q) => $q->where(static fn (Builder $q) => $q
                ->where(static fn (Builder $q) => $q->where('buyer_id', $me)->where('buyer_unread', '>', 0))
                ->orWhere(static fn (Builder $q) => $q->where('seller_id', $me)->where('seller_unread', '>', 0))))
            ->orderByDesc('last_message_at')->orderByDesc('id')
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
                'messages' => MessageResource::collection($messages->map(fn (Message $m): array => $this->messageRow($m, $conversation, $me))->all()),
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
        $blocked = Blocks::blockedBy($me, $others);
        $facts = $this->trust->of($others);

        $people = [];
        $rows = [];
        foreach ($conversations as $conversation) {
            $other = $conversation->otherThan($me);
            $people[$other] ??= $this->members->find($other);
            $rows[] = [
                'conversation' => $conversation,
                'me' => $me,
                'other' => $people[$other],
                'ad' => $cards[$conversation->listing_id] ?? null,
                'last' => $last->get($conversation->id),
                'blocked_by_me' => in_array($other, $blocked, true),
                'facts' => $facts[$other] ?? null,
            ];
        }

        return $rows;
    }

    /**
     * A message as the member sees it, with the safety warnings it set off that are meant for them.
     *
     * @return array{message: Message, me: int, warnings: list<array{key: string, text: string}>}
     */
    private function messageRow(Message $message, Conversation $conversation, int $me): array
    {
        $keys = array_values(array_filter((array) ($message->meta['warnings'] ?? []), is_string(...)));

        return ['message' => $message, 'me' => $me, 'warnings' => $this->safety->shown($keys, $conversation, $message->sender_id, $me, Locale::current())];
    }

    /** @throws ApiException not_found, for a conversation that is not the member's */
    private function conversation(string $id, int $me): Conversation
    {
        $conversation = Conversation::query()->where('public_id', $id)->first();
        if ($conversation === null || ! $conversation->hasMember($me)) {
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
