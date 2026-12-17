<?php

declare(strict_types=1);

namespace App\Modules\Messaging\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * A message in a conversation (11 §7, K-4-01): the member's own words, as written.
 *
 * @property int $id
 * @property string $public_id
 * @property int $conversation_id
 * @property int $sender_id
 * @property string|null $client_key the sending device's key, so that sending again stores it once (K-4-02)
 * @property string $kind text, image (K-5-12), offer or offer_answer (K-5-13); system and warning come later
 * @property string $body
 * @property string|null $text_script
 * @property array<string, mixed>|null $meta
 * @property array<string, mixed>|null $flags
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $delivered_at when it first reached the other side's app (K-4-02)
 * @property CarbonImmutable|null $read_at when the other side first saw it
 */
final class Message extends Model
{
    public const string TEXT = 'text';

    /** A photo (K-5-12): no words; `meta.image` has its sizes, and the files are ChatImages'. */
    public const string IMAGE = 'image';

    /**
     * A price one side offers the other (K-5-13): no words; `meta.offer` has `amount_minor`,
     * `currency` and `status` (open, accepted, declined, or replaced by a later offer).
     */
    public const string OFFER = 'offer';

    /** The other side's answer to an offer (K-5-13): `meta.answer` has the offer's id, `status` and the amount. */
    public const string OFFER_ANSWER = 'offer_answer';

    public const null UPDATED_AT = null;

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        self::creating(static function (self $message): void {
            $message->public_id ??= (string) Str::ulid();
        });
    }

    protected function casts(): array
    {
        return [
            'conversation_id' => 'integer', 'sender_id' => 'integer', 'meta' => 'array', 'flags' => 'array',
            'created_at' => 'immutable_datetime', 'delivered_at' => 'immutable_datetime', 'read_at' => 'immutable_datetime',
        ];
    }
}
