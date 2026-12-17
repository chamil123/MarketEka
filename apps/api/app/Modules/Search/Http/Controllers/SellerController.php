<?php

declare(strict_types=1);

namespace App\Modules\Search\Http\Controllers;

use App\Modules\Identity\Contracts\Affiliations;
use App\Modules\Identity\Contracts\Members;
use App\Modules\Identity\Contracts\TrustFacts;
use App\Modules\Listings\Contracts\AdCards;
use App\Modules\Listings\Contracts\ListingStates;
use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Search\Http\Resources\AdCardResource;
use App\Shared\Features\Features;
use App\Shared\Http\ApiException;
use App\Shared\I18n\Locale;
use App\Shared\Reviews\SellerRatings;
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
        private readonly Affiliations $affiliations,
    ) {}

    /**
     * A seller's profile and one page of their live ads, the newest first. A verified business's
     * profile lists its team's live ads with its own (K-5-02).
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
        if ($member === null || ! $member->isActive()) {
            throw new ApiException('not_found', 'errors.not_found', 404);
        }
        $facts = $this->trust->of([$member->id])[$member->id] ?? null;
        // A verified business's profile (and so its shop page) lists its team's ads with its own
        // (K-5-02) [A]; a team member's own profile lists theirs.
        $sellers = [$member->id];
        if ($facts !== null && $facts->shop === $member->publicId) {
            $sellers = [...$sellers, ...$this->affiliations->teamOf($member->id)];
        }
        $sold = 0;
        foreach ($sellers as $seller) {
            $counts = $this->states->countsOf($seller);
            $sold += array_sum(array_map(static fn (ListingStatus $status): int => $counts[$status->value] ?? 0, self::SELLING));
        }
        if ($sold === 0) {
            throw new ApiException('not_found', 'errors.not_found', 404);
        }

        $perPage = max(1, (int) config('search.seller.per_page'));
        $page = (int) ($data['page'] ?? 1);
        ['cards' => $cards, 'total' => $total] = $this->cards->ofSellers($sellers, $page, $perPage, Locale::current());

        return response()->json([
            'data' => [
                'id' => $member->publicId,
                // The name the member chose to show; null: none given.
                'name' => $member->displayName,
                // private or trader.
                'kind' => $member->kind->value,
                // The name of their business, verified by staff from its papers: the "Verified business" badge (K-5-01); or of the verified business whose team they work for (K-5-02). Null: neither.
                'verified_business' => $facts?->verifiedBusiness,
                // The shop page of that business (/shop/{id}, K-5-03): its owner's public id, the seller's own or that of the business whose team they work for (K-5-02). Null: none.
                'shop' => $facts?->shop,
                'phone_verified' => (bool) $facts?->phoneVerified,
                // Staff checked their identity paper (K-5-10): "ID checked". False while the check is not offered.
                'id_checked' => (bool) $facts?->identityChecked,
                'member_since' => $member->memberSince?->toIso8601ZuluString(),
                // Live ads listed below: a verified business's include its team's (K-5-02).
                'live_ads' => $total,
                // How they answer buyers (K-4-09): usually within an hour, a few hours, a day, or more, and the share of chats answered; null until there is enough to say.
                'response' => $facts?->replies?->shown(),
                /** @var array{count: int, average: float|null}|null Their published reviews (K-5-09): how many, and the average to one decimal once there are enough. Null while reviews are off. */
                'rating' => app(Features::class)->enabled('reviews') ? app(SellerRatings::class)->of($member->id)->toArray() : null,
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
