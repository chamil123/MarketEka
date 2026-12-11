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
 * @property string $kind text (offer, image, system and warning come later)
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
