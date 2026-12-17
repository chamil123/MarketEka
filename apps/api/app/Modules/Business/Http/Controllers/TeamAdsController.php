<?php

declare(strict_types=1);

namespace App\Modules\Business\Http\Controllers;

use App\Modules\Business\Actions\TeamAdTools;
use App\Modules\Business\Http\Resources\TeamAdOutcomeResource;
use App\Modules\Business\Http\Resources\TeamAdResource;
use App\Modules\Business\Http\Resources\TeamAdsView;
use App\Modules\Listings\Contracts\AdFlag;
use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Listings\Contracts\TeamAdMove;
use App\Modules\Listings\Contracts\TeamAdOutcome;
use App\Shared\Http\ApiException;
use App\Shared\I18n\Locale;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * A business's ads and its team's tools on many at once (K-5-05, BIZ-06; 09 §5.10 "Ads"): the list
 * with filters, then pause, put back on the site, mark sold, renew and new prices for the chosen
 * ones. The owner and the managers manage everyone's ads in the team, an agent their own (08 §10).
 * Only for a verified business's team, while the `business_accounts` flag is on.
 */
final class TeamAdsController
{
    public function __construct(
        private readonly TeamAdTools $tools,
        private readonly TeamAdsView $view,
    ) {}

    /**
     * The ads the member manages, the most recently changed first, a page at a time.
     *
     * Filters: `status`, `category` (a category's slug), `member` (a team member's id, for the
     * owner and managers) and `q` (words in the title). `meta.counts` counts every ad the member
     * manages by status, whatever the filters; `meta.categories` the categories they are in.
     * `meta.whole_team` says whether the member manages the whole team's ads (the owner and
     * managers) or only their own (an agent); `meta.team` is who to filter by. `meta.bulk_max` is the
     * most ads one change may name.
     *
     * @throws ApiException no_team (404), business_not_verified (409)
     */
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'status' => ['sometimes', 'string', Rule::in(self::statuses())],
            // A category's slug.
            'category' => ['sometimes', 'string', 'max:120'],
            // A team member's id.
            'member' => ['sometimes', 'string', 'size:26'],
            // Words in the title.
            'q' => ['sometimes', 'string', 'max:100'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);
        $seat = $this->tools->seat(self::member($request));
        /** @var array{status?: string, category?: string, member?: string, q?: string, page?: int|string} $data */
        $page = $this->view->page($seat, $data, Locale::current());

        return response()->json([
            'data' => TeamAdResource::collection($page['rows']),
            'meta' => [
                'page' => $page['page'],
                'last_page' => $page['last_page'],
                'total' => $page['total'],
                /** @var array{all: int, pending_review: int, live: int, returned: int, paused: int, sold: int, expired: int, removed: int} Every ad the member manages, by status. */
                'counts' => $page['counts'],
                /** @var list<array{slug: string, name: string}> The categories of those ads, by name. */
                'categories' => $page['categories'],
                // The member manages the whole team's ads (the owner and managers); false: only their own (an agent).
                'whole_team' => $page['whole_team'],
                /** @var list<array{id: string, name: string|null, role: 'owner'|'manager'|'agent', role_label: string, you: bool}> Whose ads to filter by: everyone in the team, for the owner and managers; empty for an agent. */
                'team' => $page['team'],
                // The most ads one change may name.
                'bulk_max' => TeamAdsView::bulkMax(),
            ],
        ]);
    }

    /**
     * Makes one move on each of the ads named: `pause` (live ads), `resume` (paused ads whose time
     * has not run out), `sold` (live or paused ads; final) or `renew` (ended ads, free). Each ad is
     * changed on its own: the answer says, ad by ad, whether it was done and, if not, why.
     *
     * @throws ValidationException move, ads
     * @throws ApiException no_team (404), business_not_verified (409)
     */
    public function move(Request $request): JsonResponse
    {
        $data = $request->validate([
            'move' => ['required', 'string', Rule::in(TeamAdMove::values())],
            'ads' => ['required', 'array', 'min:1', 'max:'.TeamAdsView::bulkMax()],
            'ads.*' => ['required', 'string', 'size:26', 'distinct'],
        ]);
        $seat = $this->tools->seat(self::member($request));
        /** @var list<string> $ads */
        $ads = array_values(array_map('strval', (array) $data['ads']));

        return self::outcomes($this->tools->move($seat, TeamAdMove::from((string) $data['move']), $ads, Locale::current()));
    }

    /**
     * Gives each ad named a new price, typed as in posting ("4850000", "48.5 lakhs"). Live and
     * paused ads only; it shows at once. An empty price clears it where the category allows ads
     * without one. A price outside the category's usual range is refused with `price_unusual`
     * until it is sent again with `confirmed`. Ad by ad, as for moves.
     *
     * @throws ValidationException prices
     * @throws ApiException no_team (404), business_not_verified (409)
     */
    public function prices(Request $request): JsonResponse
    {
        $data = $request->validate([
            'prices' => ['required', 'array', 'min:1', 'max:'.TeamAdsView::bulkMax()],
            'prices.*.ad' => ['required', 'string', 'size:26', 'distinct'],
            'prices.*.price' => ['present', 'nullable', 'string', 'max:40'],
            // The member checked an unusual price and confirms it.
            'prices.*.confirmed' => ['sometimes', 'boolean'],
        ]);
        $seat = $this->tools->seat(self::member($request));
        /** @var list<array{ad: string, price?: string|null, confirmed?: bool}> $prices */
        $prices = array_values((array) $data['prices']);

        return self::outcomes($this->tools->changePrices($seat, $prices, Locale::current()));
    }

    /**
     * Switches `reserved` (the item is held for a buyer; live and paused ads) or `auto_renew` (the
     * ad runs again by itself when it ends; live and paused ads) on or off for each ad named
     * (K-5-07). Neither changes what the ad says, so neither is reviewed. Ad by ad, as for moves.
     *
     * @throws ValidationException flag, on, ads
     * @throws ApiException no_team (404), business_not_verified (409)
     */
    public function flags(Request $request): JsonResponse
    {
        $data = $request->validate([
            'flag' => ['required', 'string', Rule::in(AdFlag::values())],
            'on' => ['required', 'boolean'],
            'ads' => ['required', 'array', 'min:1', 'max:'.TeamAdsView::bulkMax()],
            'ads.*' => ['required', 'string', 'size:26', 'distinct'],
        ]);
        $seat = $this->tools->seat(self::member($request));
        /** @var list<string> $ads */
        $ads = array_values(array_map('strval', (array) $data['ads']));

        return self::outcomes($this->tools->flag($seat, AdFlag::from((string) $data['flag']), (bool) $data['on'], $ads, Locale::current()));
    }

    /**
     * @param  list<TeamAdOutcome>  $outcomes
     */
    private static function outcomes(array $outcomes): JsonResponse
    {
        $done = count(array_filter($outcomes, static fn (TeamAdOutcome $outcome): bool => $outcome->done));

        return response()->json([
            'data' => TeamAdOutcomeResource::collection($outcomes),
            'meta' => [
                // How many ads were done, and how many not.
                'done' => $done,
                'failed' => count($outcomes) - $done,
            ],
        ]);
    }

    /** @return list<string> */
    private static function statuses(): array
    {
        return array_values(array_filter(ListingStatus::values(), static fn (string $status): bool => $status !== ListingStatus::Draft->value));
    }

    private static function member(Request $request): int
    {
        return (int) $request->user()?->getAuthIdentifier();
    }
}
