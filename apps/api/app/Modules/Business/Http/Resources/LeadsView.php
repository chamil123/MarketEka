<?php

declare(strict_types=1);

namespace App\Modules\Business\Http\Resources;

use App\Modules\Business\Actions\LeadInbox;
use App\Modules\Business\Actions\TeamSeat;
use App\Modules\Business\Contracts\LeadSource;
use App\Modules\Business\Contracts\LeadStatus;
use App\Modules\Business\Models\BusinessLead;
use App\Modules\Identity\Contracts\MemberData;
use App\Modules\Identity\Contracts\Members;
use App\Modules\Listings\Contracts\AdCards;
use App\Modules\Listings\Contracts\ListingStates;
use App\Shared\I18n\Locale;
use Illuminate\Database\Eloquent\Builder;

/**
 * The lead inbox as one member of the team sees it (K-5-04, 09 §5.10), in one language: a page of
 * the leads they may see, filtered, with the counts per status, the overview, and the people a
 * lead can be given to. The buyer is shown by the name they chose, never by a number.
 */
final readonly class LeadsView
{
    public function __construct(
        private LeadInbox $leads,
        private AdCards $cards,
        private ListingStates $ads,
        private Members $members,
        private TeamList $team,
    ) {}

    /**
     * @param  array{status?: string, source?: string, assignee?: string, ad?: string, page?: int|string}  $filters
     * @return array{rows: list<array<string, mixed>>, page: int, last_page: int, total: int, counts: array{all: int, new: int, contacted: int, closed: int}, summary: array{today: int, unanswered: int, overdue: int, response_seconds: int|null, unanswered_minutes: int}, can_assign: bool, team: list<array{id: string, name: string|null, role: string, role_label: string, you: bool}>}
     */
    public function page(TeamSeat $seat, array $filters, Locale $locale): array
    {
        $query = LeadInbox::visibleTo($seat);
        if (isset($filters['status'])) {
            $query->where('status', LeadStatus::from($filters['status'])->value);
        }
        if (isset($filters['source'])) {
            $query->whereNotNull(LeadSource::from($filters['source'])->firstColumn());
        }
        if (isset($filters['assignee'])) {
            $this->byAssignee($query, $seat, $filters['assignee']);
        }
        if (isset($filters['ad'])) {
            $query->where('listing_id', $this->ads->find($filters['ad'])->listingId ?? 0);
        }
        $list = $query->orderByDesc('last_activity_at')->orderByDesc('id')
            ->paginate(max(1, (int) config('members.leads.per_page')), page: max(1, (int) ($filters['page'] ?? 1)));

        /** @var list<BusinessLead> $leads */
        $leads = $list->items();
        $counts = LeadInbox::visibleTo($seat)->selectRaw('status, COUNT(*) AS total')->groupBy('status')->pluck('total', 'status')->all();

        return [
            'rows' => $this->rows($seat, $leads, $locale),
            'page' => (int) $list->currentPage(),
            'last_page' => (int) $list->lastPage(),
            'total' => (int) $list->total(),
            'counts' => [
                'all' => (int) array_sum($counts),
                'new' => (int) ($counts[LeadStatus::New->value] ?? 0),
                'contacted' => (int) ($counts[LeadStatus::Contacted->value] ?? 0),
                'closed' => (int) ($counts[LeadStatus::Closed->value] ?? 0),
            ],
            'summary' => $this->leads->summary($seat),
            'can_assign' => $seat->mayAssign(),
            'team' => $seat->mayAssign() ? $this->team->of($seat, $locale) : [],
        ];
    }

    /**
     * One lead as the member sees it.
     *
     * @return array<string, mixed>
     */
    public function one(TeamSeat $seat, BusinessLead $lead, Locale $locale): array
    {
        return $this->rows($seat, [$lead], $locale)[0];
    }

    /**
     * @param  list<BusinessLead>  $leads
     * @return list<array<string, mixed>>
     */
    private function rows(TeamSeat $seat, array $leads, Locale $locale): array
    {
        $cards = $this->cards->ofListings(array_values(array_unique(array_map(static fn (BusinessLead $lead): int => $lead->listing_id, $leads))), $locale);
        $minutes = LeadInbox::unansweredMinutes();
        /** @var array<int, MemberData|null> $people */
        $people = [];
        $person = function (?int $id) use (&$people): ?MemberData {
            if ($id === null) {
                return null;
            }
            if (! array_key_exists($id, $people)) {
                $people[$id] = $this->members->find($id);
            }

            return $people[$id];
        };

        $rows = [];
        foreach ($leads as $lead) {
            $waiting = $lead->status !== LeadStatus::Closed && $lead->waiting_since !== null;
            $waitedMinutes = $waiting ? max(0, (int) floor((now()->getTimestamp() - $lead->waiting_since->getTimestamp()) / 60)) : null;
            $seller = $person($lead->seller_id);
            $assignee = $person($lead->assigned_member_id);
            $sources = [];
            foreach (LeadSource::cases() as $source) {
                $first = $lead->firstAt($source);
                if ($first !== null) {
                    $sources[] = ['source' => $source->value, 'first_at' => $first->toIso8601ZuluString(), 'last_at' => ($lead->lastAt($source) ?? $first)->toIso8601ZuluString()];
                }
            }
            $rows[] = [
                'lead' => $lead,
                'ad' => $cards[$lead->listing_id] ?? null,
                'buyer' => $person($lead->buyer_id)?->displayName,
                'seller' => $seller === null ? null : ['id' => $seller->publicId, 'name' => $seller->displayName, 'you' => $seller->id === $seat->memberId],
                'assignee' => $lead->assigned_member_id === null || $assignee === null ? null : ['id' => $assignee->publicId, 'name' => $assignee->displayName, 'you' => $assignee->id === $seat->memberId],
                'sources' => $sources,
                'waiting_minutes' => $waitedMinutes,
                'overdue' => $waitedMinutes !== null && $waitedMinutes >= $minutes,
                'can_change_status' => $seat->mayChangeStatus($lead),
            ];
        }

        return $rows;
    }

    /**
     * `mine`, `unassigned`, or a team member's public id.
     *
     * @param  Builder<BusinessLead>  $query
     */
    private function byAssignee(Builder $query, TeamSeat $seat, string $assignee): void
    {
        match ($assignee) {
            'mine' => $query->where('assigned_member_id', $seat->memberId),
            'unassigned' => $query->whereNull('assigned_member_id'),
            default => $query->where('assigned_member_id', $this->members->findByPublicId($assignee)->id ?? 0),
        };
    }
}
