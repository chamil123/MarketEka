<?php

declare(strict_types=1);

namespace App\Modules\Business\Http\Resources;

use App\Modules\Business\Actions\TeamSeat;
use App\Modules\Identity\Contracts\Members;
use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Listings\Contracts\TeamAd;
use App\Modules\Listings\Contracts\TeamAdFilter;
use App\Modules\Listings\Contracts\TeamAds;
use App\Shared\I18n\Locale;

/**
 * The team's ads as one member sees them (K-5-05; 09 §5.10 "Ads"), in one language: a page of the
 * ads they manage, filtered, each with whose ad it is; the counts per status; the categories and,
 * for the owner and managers, the people to filter by.
 */
final readonly class TeamAdsView
{
    public function __construct(
        private TeamAds $ads,
        private Members $members,
        private TeamList $team,
    ) {}

    /** Ads on one page, and the most that one change may name. */
    public static function perPage(): int
    {
        return max(1, (int) config('members.ads.per_page'));
    }

    public static function bulkMax(): int
    {
        return max(1, (int) config('members.ads.bulk_max'));
    }

    /**
     * @param  array{status?: string, category?: string, member?: string, q?: string, page?: int|string}  $filters
     * @return array{rows: list<array{ad: TeamAd, seller: array{id: string, name: string|null, you: bool}|null}>, page: int, last_page: int, total: int, counts: array<string, int>, categories: list<array{slug: string, name: string}>, whole_team: bool, team: list<array{id: string, name: string|null, role: string, role_label: string, you: bool}>}
     */
    public function page(TeamSeat $seat, array $filters, Locale $locale): array
    {
        $sellerId = isset($filters['member']) ? ($this->members->findByPublicId($filters['member'])->id ?? 0) : null;
        $page = $this->ads->page($seat->adSellers(), new TeamAdFilter(
            status: isset($filters['status']) ? ListingStatus::from($filters['status']) : null,
            category: $filters['category'] ?? null,
            sellerId: $sellerId,
            text: $filters['q'] ?? null,
        ), (int) ($filters['page'] ?? 1), self::perPage(), $locale);

        /** @var array<int, array{id: string, name: string|null, you: bool}|null> $sellers */
        $sellers = [];
        $rows = [];
        foreach ($page->ads as $ad) {
            if (! array_key_exists($ad->sellerId, $sellers)) {
                $member = $this->members->find($ad->sellerId);
                $sellers[$ad->sellerId] = $member === null ? null : ['id' => $member->publicId, 'name' => $member->displayName, 'you' => $member->id === $seat->memberId];
            }
            $rows[] = ['ad' => $ad, 'seller' => $sellers[$ad->sellerId]];
        }

        return [
            'rows' => $rows,
            'page' => $page->page,
            'last_page' => $page->lastPage,
            'total' => $page->total,
            'counts' => ['all' => (int) array_sum($page->counts), ...$page->counts],
            'categories' => $page->categories,
            'whole_team' => $seat->seesAll(),
            'team' => $seat->seesAll() ? $this->team->of($seat, $locale) : [],
        ];
    }
}
