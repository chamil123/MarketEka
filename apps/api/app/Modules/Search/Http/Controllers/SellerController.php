<?php

declare(strict_types=1);

namespace App\Modules\Search\Http\Controllers;

use App\Modules\Identity\Contracts\Members;
use App\Modules\Identity\Contracts\TrustFacts;
use App\Modules\Listings\Contracts\AdCards;
use App\Modules\Listings\Contracts\ListingStates;
use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Search\Http\Resources\AdCardResource;
use App\Shared\Http\ApiException;
use App\Shared\I18n\Locale;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * A seller's public profile (K-2-13, ACC-05, FR-A6): who they are as buyers see them, with the
 * same trust facts as on their ads (K-4-09), and their live ads. Nothing private: no number, no
 * email, no ad that is not on the site.
 */
final class SellerController
{
    /** Statuses of an ad that was on the site: a member who had one is a seller. */
    private const array SELLING = [ListingStatus::Live, ListingStatus::Paused, ListingStatus::Sold, ListingStatus::Expired];

    public function __construct(
        private readonly Members $members,
        private readonly TrustFacts $trust,
        private readonly ListingStates $states,
        private readonly AdCards $cards,
    ) {}

    /**
     * A seller's profile and one page of their live ads, the newest first.
     *
     * A member has a profile while their account is active, once one of their ads has been on the
     * site; it is not found otherwise. `indexable`: it has enough live ads to be worth a search
     * engine's index (`search.seller.index_from`).
     *
     * @unauthenticated
     *
     * @throws ApiException not_found (404)
     * @throws ValidationException page
     */
    public function __invoke(Request $request, string $id): JsonResponse
    {
        $data = $request->validate([
            // From 1.
            'page' => ['sometimes', 'integer', 'min:1', 'max:1000'],
        ]);
        $member = $this->members->findByPublicId($id);
        $counts = $member === null ? [] : $this->states->countsOf($member->id);
        $sold = array_sum(array_map(static fn (ListingStatus $status): int => $counts[$status->value] ?? 0, self::SELLING));
        if ($member === null || ! $member->isActive() || $sold === 0) {
            throw new ApiException('not_found', 'errors.not_found', 404);
        }

        $facts = $this->trust->of([$member->id])[$member->id] ?? null;
        $perPage = max(1, (int) config('search.seller.per_page'));
        $page = (int) ($data['page'] ?? 1);
        ['cards' => $cards, 'total' => $total] = $this->cards->ofSeller($member->id, $page, $perPage, Locale::current());

        return response()->json([
            'data' => [
                'id' => $member->publicId,
                // The name the member chose to show; null: none given.
                'name' => $member->displayName,
                // private or trader.
                'kind' => $member->kind->value,
                // The name of their business, verified by staff from its papers: the "Verified business" badge (K-5-01). Null: not a verified business.
                'verified_business' => $facts?->verifiedBusiness,
                'phone_verified' => (bool) $facts?->phoneVerified,
                'member_since' => $member->memberSince?->toIso8601ZuluString(),
                'live_ads' => $total,
                // How they answer buyers (K-4-09): usually within an hour, a few hours, a day, or more, and the share of chats answered; null until there is enough to say.
                'response' => $facts?->replies?->shown(),
                'indexable' => $total >= (int) config('search.seller.index_from'),
                'page' => $page,
                'per_page' => (int) $perPage,
                'last_page' => (int) max(1, ceil($total / $perPage)),
                /** @var list<AdCardResource> */
                'ads' => AdCardResource::collection($cards)->resolve($request),
            ],
        ]);
    }
}
