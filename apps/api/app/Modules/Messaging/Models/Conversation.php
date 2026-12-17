<?php

declare(strict_types=1);

namespace App\Modules\Messaging\Models;

use App\Shared\Teams\TeamConversation;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * One conversation about one ad between its seller and one buyer (11 §7, K-4-01).
 *
 * Two sides: the buyer, and the seller's side. About an ad of a business's team (K-5-04,
 * `business_id`), the seller's side is the business: the members of its team who may answer
 * (TeamAccess) read and write as the seller, share its unread count and its first answer, and the
 * buyer sees the business. Each message keeps the member who wrote it (`sender_id`).
 *
 * @property int $id
 * @property string $public_id
 * @property int $listing_id
 * @property int $buyer_id
 * @property int $seller_id
 * @property int|null $business_id the business whose team answers it (K-5-04): set when it starts, if the seller then sold for a verified business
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

    /** The member is its buyer; anyone else who reads it is on the seller's side (its seller, or their team, K-5-04). */
    public function isBuyer(int $memberId): bool
    {
        return $memberId === $this->buyer_id;
    }

    /**
     * The other side, for one of its members: the seller for the buyer, the buyer for anyone on
     * the seller's side.
     */
    public function otherThan(int $memberId): int
    {
        return $memberId === $this->buyer_id ? $this->seller_id : $this->buyer_id;
    }

    /** Who stands for the member's side: the buyer, or the seller for anyone on the seller's side (K-5-04: blocks are the seller's). */
    public function partyOf(int $memberId): int
    {
        return $memberId === $this->buyer_id ? $this->buyer_id : $this->seller_id;
    }

    /** The member's unread messages in it: the seller's side shares one count (K-5-04). */
    public function unreadFor(int $memberId): int
    {
        return $memberId === $this->buyer_id ? $this->buyer_unread : $this->seller_unread;
    }

    /**
     * The messages the other side wrote, for one who reads it: the seller's side's for the buyer,
     * the buyer's for anyone on the seller's side.
     *
     * @param  Builder<Message>  $messages
     * @return Builder<Message>
     */
    public function fromOtherSide(Builder $messages, int $memberId): Builder
    {
        return $memberId === $this->buyer_id
            ? $messages->where('sender_id', '!=', $this->buyer_id)
            : $messages->where('sender_id', $this->buyer_id);
    }

    /** As a business's team sees it (K-5-04); null when no business answers it. */
    public function forTeam(): ?TeamConversation
    {
        return $this->business_id === null ? null
            : new TeamConversation($this->public_id, $this->business_id, $this->listing_id, $this->buyer_id, $this->seller_id);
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
