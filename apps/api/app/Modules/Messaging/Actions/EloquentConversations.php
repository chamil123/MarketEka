<?php

declare(strict_types=1);

namespace App\Modules\Messaging\Actions;

use App\Modules\Messaging\Contracts\ConversationParties;
use App\Modules\Messaging\Contracts\Conversations;
use App\Modules\Messaging\Contracts\TranscriptMessage;
use App\Modules\Messaging\Models\Conversation;
use App\Modules\Messaging\Models\Message;

final readonly class EloquentConversations implements Conversations
{
    public function __construct(private ConversationAccess $access) {}

    public function ofMember(string $publicId, int $memberId): ?ConversationParties
    {
        $conversation = Conversation::query()->where('public_id', $publicId)->first();
        if ($conversation === null || ! $this->access->allows($conversation, $memberId)) {
            return null;
        }

        return self::parties($conversation);
    }

    public function find(int $id): ?ConversationParties
    {
        $conversation = Conversation::query()->find($id);

        return $conversation === null ? null : self::parties($conversation);
    }

    public function findByPublicId(string $publicId): ?ConversationParties
    {
        $conversation = Conversation::query()->where('public_id', $publicId)->first();

        return $conversation === null ? null : self::parties($conversation);
    }

    public function transcript(int $id, int $limit): array
    {
        $messages = Message::query()->where('conversation_id', $id)->orderByDesc('id')->limit(max(1, $limit))->get()->reverse();

        $transcript = [];
        foreach ($messages as $message) {
            $transcript[] = self::transcribed($message);
        }

        return $transcript;
    }

    public function message(int $conversationId, string $messageId): ?TranscriptMessage
    {
        $message = Message::query()->where('conversation_id', $conversationId)->where('public_id', $messageId)->first();

        return $message === null ? null : self::transcribed($message);
    }

    public function image(int $conversationId, string $messageId): ?string
    {
        $conversation = Conversation::query()->find($conversationId);
        $message = $conversation === null ? null : Message::query()->where('conversation_id', $conversation->id)->where('public_id', $messageId)->first();

        return $conversation === null || $message === null ? null : app(ChatImages::class)->bytes($conversation, $message, ChatImages::FULL);
    }

    private static function transcribed(Message $message): TranscriptMessage
    {
        $warnings = $message->meta['warnings'] ?? [];

        return new TranscriptMessage(
            $message->public_id,
            $message->sender_id,
            $message->body,
            $message->text_script,
            is_array($warnings) ? array_values(array_map(strval(...), $warnings)) : [],
            $message->created_at ?? now()->toImmutable(),
            $message->kind === Message::IMAGE,
            ...self::offer($message),
        );
    }

    /** @return array{offer?: string, amountMinor?: int, currency?: string} */
    private static function offer(Message $message): array
    {
        $data = match ($message->kind) {
            Message::OFFER => $message->meta['offer'] ?? null,
            Message::OFFER_ANSWER => $message->meta['answer'] ?? null,
            default => null,
        };
        if (! is_array($data)) {
            return [];
        }

        return [
            'offer' => $message->kind === Message::OFFER ? 'offer' : (($data['status'] ?? '') === 'accepted' ? 'offer_accepted' : 'offer_declined'),
            'amountMinor' => (int) ($data['amount_minor'] ?? 0),
            'currency' => (string) ($data['currency'] ?? 'LKR'),
        ];
    }

    private static function parties(Conversation $conversation): ConversationParties
    {
        return new ConversationParties($conversation->id, $conversation->public_id, $conversation->listing_id, $conversation->buyer_id, $conversation->seller_id, $conversation->business_id);
    }
}
