<?php

declare(strict_types=1);

namespace App\Modules\Messaging\Http\Resources;

use App\Modules\Messaging\Models\Message;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A message as one side of the conversation sees it (K-4-01): the member's own words, with the
 * language they were written in, and, for the member's own messages, whether it has reached the
 * other side's app and whether they have seen it (K-4-02), and the safety warnings it set off that
 * are meant for the member (K-4-05).
 *
 * @property array{message: Message, me: int, warnings?: list<array{key: string, text: string}>} $resource
 */
final class MessageResource extends JsonResource
{
    private const array LANG = ['sinh' => 'si', 'taml' => 'ta', 'latn' => 'en'];

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var array{message: Message, me: int, warnings?: list<array{key: string, text: string}>} $row */
        $row = $this->resource;
        $message = $row['message'];

        $mine = $message->sender_id === $row['me'];

        return [
            'id' => (string) $message->public_id,
            'from_me' => $mine,
            // The key the member's device sent it with (K-4-02), so the device knows it arrived;
            // null for the other side's messages.
            'client_key' => $mine && $message->client_key !== null ? (string) $message->client_key : null,
            // text now; offers, images and Marketeka's own notes come later.
            'kind' => (string) $message->kind,
            // As written. Show it as plain text: a link in it is never made clickable (K-4-05, 09 §5.6).
            'body' => (string) $message->body,
            // The language it was written in (en, si, ta), for its `lang` attribute; null when mixed.
            'text_lang' => self::LANG[$message->text_script ?? ''] ?? null,
            'sent_at' => $message->created_at?->toIso8601ZuluString(),
            // When it first reached the other side's app (their inbox or the conversation); null until then.
            'delivered_at' => $message->delivered_at?->toIso8601ZuluString(),
            // When the other side first saw it; null while unseen.
            'read_at' => $message->read_at?->toIso8601ZuluString(),
            /** @var list<array{key: string, text: string}> Safety warnings for the member under this message (an advance payment, a receipt, a link, a request for a code), in the request's language. */
            'warnings' => array_map(static fn (array $w): array => ['key' => (string) $w['key'], 'text' => (string) $w['text']], $row['warnings'] ?? []),
        ];
    }
}
