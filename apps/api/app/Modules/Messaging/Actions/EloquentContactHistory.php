<?php

declare(strict_types=1);

namespace App\Modules\Messaging\Actions;

use App\Modules\Listings\Contracts\ListingStates;
use App\Modules\Messaging\Contracts\ContactHistory;
use App\Modules\Messaging\Contracts\ContactProof;
use App\Modules\Messaging\Models\ContactReveal;
use App\Modules\Messaging\Models\Conversation;
use Carbon\CarbonImmutable;

/**
 * Contact proofs from conversations and reveals (K-5-09). A conversation counts once the seller's
 * side answered (`first_reply_at`), so a buyer's message left unanswered is not a dealing. A reveal
 * names its seller through the ad.
 */
final readonly class EloquentContactHistory implements ContactHistory
{
    public function __construct(private ListingStates $ads) {}

    public function proofOf(int $memberId, int $listingId): ?ContactProof
    {
        $chat = Conversation::query()->where('buyer_id', $memberId)->where('listing_id', $listingId)->whereNotNull('first_reply_at')->first();
        if ($chat !== null) {
            return new ContactProof(ContactProof::CHAT, (int) $chat->id, $listingId, (int) $chat->seller_id, CarbonImmutable::parse($chat->first_reply_at));
        }
        $reveal = ContactReveal::query()->where('viewer_user_id', $memberId)->where('listing_id', $listingId)->orderBy('created_at')->orderBy('id')->first();
        if ($reveal === null) {
            return null;
        }
        $sellerId = $this->ads->findById($listingId)?->sellerId;

        return $sellerId === null ? null : new ContactProof(ContactProof::REVEAL, (int) $reveal->id, $listingId, $sellerId, CarbonImmutable::parse($reveal->created_at));
    }

    public function contactedSince(int $memberId, CarbonImmutable $since, int $limit): array
    {
        /** @var array<int, ContactProof> $proofs */
        $proofs = [];
        foreach (Conversation::query()->where('buyer_id', $memberId)->whereNotNull('first_reply_at')->where('first_reply_at', '>=', $since)
            ->orderByDesc('first_reply_at')->limit($limit)->get() as $chat) {
            $proofs[(int) $chat->listing_id] = new ContactProof(ContactProof::CHAT, (int) $chat->id, (int) $chat->listing_id, (int) $chat->seller_id, CarbonImmutable::parse($chat->first_reply_at));
        }
        foreach (ContactReveal::query()->where('viewer_user_id', $memberId)->where('created_at', '>=', $since)
            ->whereNotIn('listing_id', array_keys($proofs) ?: [0])
            ->selectRaw('listing_id, min(id) as id, min(created_at) as created_at')->groupBy('listing_id')
            ->orderByDesc('created_at')->limit($limit)->get() as $reveal) {
            $sellerId = $this->ads->findById((int) $reveal->listing_id)?->sellerId;
            if ($sellerId !== null) {
                $proofs[(int) $reveal->listing_id] = new ContactProof(ContactProof::REVEAL, (int) $reveal->id, (int) $reveal->listing_id, $sellerId, CarbonImmutable::parse($reveal->created_at));
            }
        }
        $list = array_values($proofs);
        usort($list, static fn (ContactProof $a, ContactProof $b): int => $b->at <=> $a->at);

        return array_slice($list, 0, $limit);
    }
}
