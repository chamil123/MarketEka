<?php

declare(strict_types=1);

namespace App\Modules\Messaging\Http\Resources;

use App\Modules\Identity\Contracts\MemberData;
use App\Modules\Identity\Contracts\MemberFacts;
use App\Modules\Listings\Contracts\AdCard;
use App\Modules\Messaging\Models\Conversation;
use App\Modules\Messaging\Models\Message;
use App\Shared\I18n\Text;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A conversation as the member sees it (K-4-01, 09 §5.6): whether they are buying or selling,
 * the other person, the ad as it is now, the last message and how many they have not read.
 *
 * @property array{conversation: Conversation, me: int, other: MemberData|null, ad: AdCard|null, last: Message|null, blocked_by_me: bool} $resource
 */
final class ConversationResource extends JsonResource
{
    private const array LANG = ['sinh' => 'si', 'taml' => 'ta', 'latn' => 'en'];

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var array{conversation: Conversation, me: int, other: MemberData|null, ad: AdCard|null, last: Message|null, blocked_by_me: bool, facts: MemberFacts|null} $row */
        $row = $this->resource;
        $conversation = $row['conversation'];
        $other = $row['other'];
        $ad = $row['ad'];
        $last = $row['last'];

        return [
            'id' => (string) $conversation->public_id,
            /** @var 'buying'|'selling' The member is the buyer (about another's ad) or the seller. */
            'role' => $conversation->buyer_id === $row['me'] ? 'buying' : 'selling',
            /** @var 'open'|'blocked'|'closed' `blocked`: one side blocked the other, and neither can write (K-4-07). */
            'status' => (string) $conversation->status,
            // The member blocked the other person, and may unblock them (K-4-07). False when only the other side blocked.
            'blocked_by_me' => (bool) $row['blocked_by_me'],
            /** @var array{id: string, name: string|null, kind: string, verified_business: string|null, phone_verified: bool, member_since: string|null, new_member: bool, reachable: bool, response: array{speed: 'hour'|'hours'|'day'|'days', rate: int}|null}|null The other person; null when their account is gone. `name` null: none given. `verified_business`: their business's name, verified by staff (K-5-01); null: not a verified business. `new_member`: the account is younger than `chat.new_member_days`, shown as a label (K-4-05). `reachable`: their account is active, so they can be written to. `response`: how they answer buyers (K-4-09), null until there is enough to say. */
            'other' => $other === null ? null : [
                'id' => (string) $other->publicId,
                'name' => $other->displayName,
                'kind' => (string) $other->kind->value,
                'verified_business' => $row['facts']?->verifiedBusiness,
                'phone_verified' => (bool) $other->hasVerifiedPhone(),
                'member_since' => $other->memberSince?->toIso8601ZuluString(),
                'new_member' => $other->joinedWithin((int) config('chat.new_member_days')),
                'reachable' => (bool) $other->isActive(),
                'response' => $row['facts']?->replies?->shown(),
            ],
            /** @var array{id: string, slug: string, title: string, text_lang: string|null, price: array{amount_minor: int, currency: string, period: string|null}|null, photo: string|null, shown: bool, available: bool}|null The ad as it is now; the price's `period` as on its card (K-2-10). `shown`: its page can be opened; `available`: it is live. */
            'ad' => $ad === null ? null : [
                'id' => (string) $ad->publicId,
                'slug' => (string) $ad->slug,
                'title' => (string) $ad->title,
                'text_lang' => $ad->textLang,
                'price' => $ad->priceMinor === null ? null : ['amount_minor' => (int) $ad->priceMinor, 'currency' => (string) $ad->currency, 'period' => $ad->pricePeriod],
                'photo' => $ad->photo,
                'shown' => (bool) $ad->shown,
                'available' => (bool) $ad->available,
            ],
            /** @var array{body: string, text_lang: string|null, from_me: bool, sent_at: string|null}|null The last message, its start only. */
            'last_message' => $last === null ? null : [
                'body' => Text::truncate($last->body, (int) config('chat.preview_letters')),
                'text_lang' => self::LANG[$last->text_script ?? ''] ?? null,
                'from_me' => $last->sender_id === $row['me'],
                'sent_at' => $last->created_at?->toIso8601ZuluString(),
            ],
            // Messages the member has not read in it.
            'unread' => (int) $conversation->unreadFor($row['me']),
            'last_message_at' => $conversation->last_message_at?->toIso8601ZuluString(),
        ];
    }
}
