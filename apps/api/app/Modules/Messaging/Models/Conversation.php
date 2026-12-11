<?php

declare(strict_types=1);

namespace App\Modules\Messaging\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * One conversation about one ad between its seller and one buyer (11 §7, K-4-01).
 *
 * @property int $id
 * @property string $public_id
 * @property int $listing_id
 * @property int $buyer_id
 * @property int $seller_id
 * @property int|null $business_id
 * @property string $status open, blocked (either side blocked the other, K-4-07) or closed
 * @property CarbonImmutable|null $last_message_at
 * @property CarbonImmutable|null $first_reply_at when the seller first answered (K-4-09)
 * @property int $buyer_unread
 * @property int $seller_unread
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
final class Conversation extends Model
{
    public const string OPEN = 'open';

    public const string BLOCKED = 'blocked';

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        self::creating(static function (self $conversation): void {
            $conversation->public_id ??= (string) Str::ulid();
        });
    }

    /** The member is its buyer or its seller. */
    public function hasMember(int $memberId): bool
    {
        return $memberId === $this->buyer_id || $memberId === $this->seller_id;
    }

    /** The other side, for one of its members. */
    public function otherThan(int $memberId): int
    {
        return $memberId === $this->buyer_id ? $this->seller_id : $this->buyer_id;
    }

    /** The member's unread messages in it. */
    public function unreadFor(int $memberId): int
    {
        return $memberId === $this->buyer_id ? $this->buyer_unread : $this->seller_unread;
    }

    protected function casts(): array
    {
        return [
            'listing_id' => 'integer', 'buyer_id' => 'integer', 'seller_id' => 'integer', 'business_id' => 'integer',
            'buyer_unread' => 'integer', 'seller_unread' => 'integer', 'last_message_at' => 'immutable_datetime', 'first_reply_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime',
        ];
    }
}
