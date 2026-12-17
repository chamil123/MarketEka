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
 * are meant for the member (K-4-05). On the seller's side of a business's conversation (K-5-04),
 * a colleague's message is the member's side's, with the colleague's name.
 *
 * @property array{message: Message, me: int, by_us?: bool, author?: string|null, warnings?: list<array{key: string, text: string}>} $resource
 */
final class MessageResource extends JsonResource
{
    private const array LANG = ['sinh' => 'si', 'taml' => 'ta', 'latn' => 'en'];

    /** @return array{width: int, height: int, thumb_width: int, thumb_height: int}|null */
    private static function image(Message $message): ?array
    {
        $image = $message->kind === Message::IMAGE ? ($message->meta['image'] ?? null) : null;
        if (! is_array($image)) {
            return null;
        }

        return [
            'width' => (int) ($image['width'] ?? 0),
            'height' => (int) ($image['height'] ?? 0),
            'thumb_width' => (int) ($image['thumb_width'] ?? 0),
            'thumb_height' => (int) ($image['thumb_height'] ?? 0),
        ];
    }

    /** @return array{amount_minor: int, currency: string, status: string, answers: string|null}|null */
    private static function offer(Message $message): ?array
    {
        $offer = match ($message->kind) {
            Message::OFFER => $message->meta['offer'] ?? null,
            Message::OFFER_ANSWER => $message->meta['answer'] ?? null,
            default => null,
        };
        if (! is_array($offer)) {
            return null;
        }

        return [
            'amount_minor' => (int) ($offer['amount_minor'] ?? 0),
            'currency' => (string) ($offer['currency'] ?? 'LKR'),
            'status' => (string) ($offer['status'] ?? 'open'),
            'answers' => $message->kind === Message::OFFER_ANSWER ? (string) ($offer['offer'] ?? '') : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var array{message: Message, me: int, by_us?: bool, author?: string|null, warnings?: list<array{key: string, text: string}>} $row */
        $row = $this->resource;
        $message = $row['message'];

        $mine = $message->sender_id === $row['me'];
        $byUs = $row['by_us'] ?? $mine;

        return [
            'id' => (string) $message->public_id,
            // The member wrote it.
            'from_me' => $mine,
            // The member's side wrote it: the member, or, on the seller's side of a business's conversation, a colleague (K-5-04). Draw it as the member's own.
            'by_us' => (bool) $byUs,
            // Who in the team wrote it, for the team only (K-5-04): a colleague's name ('' when they gave none); null for the member's own messages, the other side's and outside a business.
            'author' => isset($row['author']) ? (string) $row['author'] : null,
            // The key the member's device sent it with (K-4-02), so the device knows it arrived;
            // null for the other side's messages.
            'client_key' => $mine && $message->client_key !== null ? (string) $message->client_key : null,
            // text, image (K-5-12), offer or offer_answer (K-5-13); Marketeka's own notes come later.
            'kind' => (string) $message->kind,
            /** @var array{width: int, height: int, thumb_width: int, thumb_height: int}|null A photo's sizes in pixels, for `kind` image (its `body` is empty): the photo is GET /conversations/{id}/messages/{message}/image, with `?size=thumb` for the small one. Null for any other kind. */
            'image' => self::image($message),
            /** @var array{amount_minor: int, currency: string, status: string, answers: string|null}|null A price offered (`kind` offer; `status` open, accepted, declined or replaced; the side that did not make it answers an open one), or the answer to one (`kind` offer_answer; `status` accepted or declined, `answers` the offer's message id). No words in `body`. Null for any other kind. An offer is not a payment. */
            'offer' => self::offer($message),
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
