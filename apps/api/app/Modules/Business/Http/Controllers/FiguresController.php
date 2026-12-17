<?php

declare(strict_types=1);

namespace App\Modules\Business\Http\Controllers;

use App\Modules\Business\Actions\TeamAdTools;
use App\Modules\Business\Http\Resources\AdFigureRowResource;
use App\Modules\Business\Http\Resources\TeamList;
use App\Modules\Identity\Contracts\Members;
use App\Modules\Listings\Contracts\AdFigureRow;
use App\Modules\Listings\Contracts\AdFigures;
use App\Shared\Http\ApiException;
use App\Shared\I18n\Locale;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * A business's analytics (K-5-08, BIZ-04; 09 §5.10 "Analytics"): its ads' figures by period, with
 * the days before to compare, each day's views and contacts, the ads by views beside their
 * category's average, and the live ads seen but never contacted. The owner and the managers see
 * the whole team's ads (or one member's), an agent their own, as in the team's ads (K-5-05). Only
 * for a verified business's team, while the `business_accounts` flag is on.
 */
final readonly class FiguresController
{
    public function __construct(
        private TeamAdTools $tools,
        private AdFigures $figures,
        private Members $members,
        private TeamList $team,
    ) {}

    /**
     * The figures of the last `days` days, today included (Sri Lanka's days). `days` is one of
     * `meta.periods` (30 when left out); `member`: one team member's ads, for the owner and
     * managers. `previous` covers as many days just before. `ads` lists the most viewed ads
     * first (up to 50), then live ads not seen yet; `ads_total` counts every ad with figures or
     * live in the period. `quiet`: live ads seen at least 10 times with no contact.
     *
     * @throws ApiException no_team (404), business_not_verified (409)
     */
    public function __invoke(Request $request): JsonResponse
    {
        $periods = self::periods();
        $data = $request->validate([
            // One of meta.periods.
            'days' => ['sometimes', 'integer', 'min:1', 'max:366'],
            // A team member's id.
            'member' => ['sometimes', 'string', 'size:26'],
        ]);
        if (isset($data['days']) && ! in_array((int) $data['days'], $periods, true)) {
            throw ValidationException::withMessages(['days' => trans('validation.in', ['attribute' => 'days'])]);
        }
        $seat = $this->tools->seat((int) $request->user()?->getAuthIdentifier());
        $locale = Locale::current();

        $sellers = $seat->adSellers();
        if (isset($data['member']) && $seat->seesAll()) {
            $member = $this->members->findByPublicId((string) $data['member']);
            $sellers = $member !== null && in_array($member->id, $sellers, true) ? [$member->id] : [];
        }
        $days = (int) ($data['days'] ?? $periods[0]);
        $report = $this->figures->report($sellers, $days, $locale);

        /** @var array<int, array{id: string, name: string|null, you: bool}|null> $people */
        $people = [];
        $row = function (AdFigureRow $ad) use (&$people, $seat): array {
            if (! array_key_exists($ad->sellerId, $people)) {
                $member = $this->members->find($ad->sellerId);
                $people[$ad->sellerId] = $member === null ? null : ['id' => $member->publicId, 'name' => $member->displayName, 'you' => $member->id === $seat->memberId];
            }

            return ['ad' => $ad, 'seller' => $people[$ad->sellerId]];
        };

        return response()->json([
            'data' => [
                'days' => $days,
                // The first and the last day (today), Y-m-d in Sri Lanka.
                'from' => $report->from,
                'to' => $report->to,
                /** @var array{views: int, reveals: int, whatsapp: int, chats: int, saves: int, contacts: int} */
                'totals' => $report->totals->toArray(),
                /** @var array{views: int, reveals: int, whatsapp: int, chats: int, saves: int, contacts: int} The same, for as many days just before. */
                'previous' => $report->previous->toArray(),
                /** @var list<array{date: string, views: int, contacts: int}> Every day of the period, the oldest first. */
                'series' => $report->days,
                'ads' => AdFigureRowResource::collection(array_map($row, $report->ads)),
                'ads_total' => $report->adsTotal,
                'quiet' => AdFigureRowResource::collection(array_map($row, $report->quiet)),
            ],
            'meta' => [
                /** @var list<int> The periods offered, in days; the first is the default. */
                'periods' => $periods,
                // The member sees the whole team's ads (the owner and managers); false: only their own (an agent).
                'whole_team' => $seat->seesAll(),
                /** @var list<array{id: string, name: string|null, role: 'owner'|'manager'|'agent', role_label: string, you: bool}> Whose ads to filter by: everyone in the team, for the owner and managers; empty for an agent. */
                'team' => $seat->seesAll() ? $this->team->of($seat, $locale) : [],
                /** @var int The views that make an ad without contacts worth a look. */
                'quiet_min_views' => max(1, (int) config('listings.stats.quiet_min_views')),
            ],
        ]);
    }

    /** @return non-empty-list<int> */
    private static function periods(): array
    {
        $periods = array_values(array_map('intval', (array) config('members.figures.periods')));

        return $periods === [] ? [30] : $periods;
    }
}
