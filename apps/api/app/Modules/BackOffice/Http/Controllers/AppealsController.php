<?php

declare(strict_types=1);

namespace App\Modules\BackOffice\Http\Controllers;

use App\Modules\BackOffice\Http\CurrentStaff;
use App\Modules\BackOffice\Http\DecisionSummary;
use App\Modules\Catalogue\Contracts\CannedReplies;
use App\Modules\Identity\Contracts\Members;
use App\Modules\Identity\Contracts\StaffPermission;
use App\Modules\Trust\Contracts\Appeals;
use App\Shared\Http\ApiException;
use App\Shared\I18n\Locale;
use App\Shared\Table\TableQuery;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Appeals (K-2-19, MODERATION.md §5): sellers' appeals of returns and removals, the oldest first,
 * each decided by someone other than the moderator who made the decision. Uphold it with a
 * sentence for the seller (the ready notes of the decision's rule are offered, in the seller's
 * language: K-L-04), or overturn it: the ad goes live. Nobody here changes what an ad says.
 */
final class AppealsController
{
    public function __construct(
        private readonly Appeals $appeals,
        private readonly DecisionSummary $summary,
        private readonly CannedReplies $replies,
        private readonly Members $members,
    ) {}

    public function index(Request $request): Response
    {
        $query = TableQuery::fromRequest($request, sortable: ['sent_at'], defaultSort: 'sent_at', defaultDirection: 'asc');
        $rows = $this->appeals->waitingList($query)->map(function (array $row): array {
            return [
                'id' => $row['id'],
                'title' => $row['title'],
                'decision' => $row['decision'],
                'rule_code' => $row['rule_code'],
                'decided_by' => $this->summary->name($row['decided_by']),
                'sent_at' => $this->summary->time($row['sent_at']),
                'url' => route('backoffice.moderation.appeals.show', $row['id'], false),
            ];
        });

        return Inertia::render('moderation/Appeals', [
            'appeals' => $rows->toArray(),
            'query' => $query->toArray(),
            'urls' => ['queue' => route('backoffice.moderation.index', absolute: false)],
        ]);
    }

    public function show(Request $request, int $id): Response
    {
        $locale = Locale::current();
        $appeal = $this->appeals->find($id) ?? abort(404);
        $staff = CurrentStaff::of($request);
        $own = $staff !== null && $staff->id === $appeal['decision']['staff_id'];

        return Inertia::render('moderation/Appeal', [
            'appeal' => [
                'id' => $appeal['id'],
                'status' => $appeal['status'],
                'text' => $appeal['text'],
                'sent_at' => $this->summary->time($appeal['sent_at']),
                'decided_at' => $appeal['decided_at'] === null ? null : $this->summary->time($appeal['decided_at']),
                'outcome_note' => $appeal['outcome_note'],
                'reviewed_by' => $this->summary->name($appeal['reviewed_by']),
                'title' => $appeal['title'],
                'decision' => $this->summary->of($appeal['decision'], $locale),
            ],
            'own_decision' => $own,
            'can_decide' => $appeal['status'] === 'open' && ! $own && $staff?->can(StaffPermission::AdsModerate) === true,
            'replies' => $this->replies->active(),
            'seller_locale' => $this->members->find($appeal['seller_id'])?->locale->value ?? 'en',
            'urls' => [
                'ad' => $appeal['listing'] === '' ? null : route('backoffice.moderation.show', $appeal['listing'], false),
                'uphold' => route('backoffice.moderation.appeals.uphold', $id, false),
                'overturn' => route('backoffice.moderation.appeals.overturn', $id, false),
                'list' => route('backoffice.moderation.appeals.index', absolute: false),
            ],
        ]);
    }

    public function uphold(Request $request, int $id): RedirectResponse
    {
        $note = (string) $request->input('note', '');

        return $this->decide($request, $id, 'upheld', fn (int $staffId) => $this->appeals->uphold($id, $staffId, $note));
    }

    public function overturn(Request $request, int $id): RedirectResponse
    {
        $note = (string) $request->input('note', '');

        return $this->decide($request, $id, 'overturned', fn (int $staffId) => $this->appeals->overturn($id, $staffId, $note));
    }

    /**
     * @param  Closure(int): void  $decision
     */
    private function decide(Request $request, int $id, string $outcome, Closure $decision): RedirectResponse
    {
        $appeal = $this->appeals->find($id) ?? abort(404);
        $staff = CurrentStaff::of($request) ?? abort(403);

        try {
            $decision($staff->id);
        } catch (ApiException $e) {
            if (! in_array($e->errorCode, ['appeal_decided', 'appeal_own_decision', 'listing_move_not_allowed'], true)) {
                throw $e;
            }

            return redirect()->route('backoffice.moderation.appeals.show', $id)->with('status', ['tone' => 'error', 'message' => (string) __($e->getMessage(), $e->params)]);
        }

        return redirect()->route('backoffice.moderation.appeals.index')
            ->with('status', ['tone' => 'success', 'message' => __("backoffice::moderation.appeals.done.{$outcome}", ['title' => $appeal['title']])]);
    }
}
