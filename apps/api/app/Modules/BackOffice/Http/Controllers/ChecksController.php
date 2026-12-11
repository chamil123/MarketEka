<?php

declare(strict_types=1);

namespace App\Modules\BackOffice\Http\Controllers;

use App\Modules\BackOffice\Http\CurrentStaff;
use App\Modules\BackOffice\Http\DecisionSummary;
use App\Modules\Catalogue\Contracts\CannedReplies;
use App\Modules\Catalogue\Contracts\RuleCodeData;
use App\Modules\Catalogue\Contracts\RuleCodes;
use App\Modules\Identity\Contracts\Members;
use App\Modules\Identity\Contracts\StaffPermission;
use App\Modules\Listings\Contracts\ListingStates;
use App\Modules\Trust\Contracts\CheckKind;
use App\Modules\Trust\Contracts\DecisionChecks;
use App\Shared\Http\ApiException;
use App\Shared\I18n\Locale;
use App\Shared\Table\TableQuery;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Second looks (K-2-19, MODERATION.md §1.5, §2), each by someone other than whoever decided:
 * removals under a severe rule (confirm, or reverse: the ad goes live), and a sample of the ads
 * the risk rules approved (confirm, or remove with a rule).
 */
final class ChecksController
{
    public function __construct(
        private readonly DecisionChecks $checks,
        private readonly DecisionSummary $summary,
        private readonly RuleCodes $rules,
        private readonly CannedReplies $replies,
        private readonly ListingStates $ads,
        private readonly Members $members,
    ) {}

    public function index(Request $request): Response
    {
        $query = TableQuery::fromRequest($request, sortable: ['created_at'], filterable: ['kind'], defaultSort: 'created_at', defaultDirection: 'asc');

        return Inertia::render('moderation/Checks', [
            'checks' => $this->checks->waitingList($query)->map(fn (array $row): array => [
                'id' => $row['id'],
                'kind' => $row['kind'],
                'title' => $row['title'],
                'rule_code' => $row['rule_code'],
                'decided_by' => $this->summary->name($row['decided_by']),
                'created_at' => $this->summary->time($row['created_at']),
                'url' => route('backoffice.moderation.checks.show', $row['id'], false),
            ])->toArray(),
            'query' => $query->toArray(),
            'kinds' => array_map(static fn (CheckKind $kind): string => $kind->value, CheckKind::cases()),
            'urls' => ['queue' => route('backoffice.moderation.index', absolute: false)],
        ]);
    }

    public function show(Request $request, int $id): Response
    {
        $locale = Locale::current();
        $check = $this->checks->find($id) ?? abort(404);
        $staff = CurrentStaff::of($request);
        $own = $staff !== null && $check['decision']['staff_id'] !== null && $staff->id === $check['decision']['staff_id'];

        return Inertia::render('moderation/Check', [
            'check' => [
                'id' => $check['id'],
                'kind' => $check['kind'],
                'status' => $check['status'],
                'note' => $check['note'],
                'checked_by' => $this->summary->name($check['checked_by']),
                'created_at' => $this->summary->time($check['created_at']),
                'checked_at' => $check['checked_at'] === null ? null : $this->summary->time($check['checked_at']),
                'title' => $check['title'],
                'listing_status' => $check['listing_status'],
                'decision' => $this->summary->of($check['decision'], $locale),
            ],
            'own_decision' => $own,
            'can_decide' => $check['status'] === 'open' && ! $own && $staff?->can(StaffPermission::AdsModerate) === true,
            // A sampled ad that should not be live is removed with one of these rules.
            'rules' => array_values(array_map(static fn (RuleCodeData $rule): array => [
                'code' => $rule->code,
                'group' => $rule->groupName($locale),
                'title' => $rule->title($locale),
                'explanation' => $rule->explanation($locale),
                'fix_hint' => $rule->fixHint($locale),
                'severity' => $rule->severity->value,
            ], array_filter($this->rules->all(), static fn (RuleCodeData $rule): bool => $rule->removes()))),
            // Ready notes for the seller when a sampled ad is removed (K-L-04), and the seller's language.
            'replies' => $check['kind'] === 'sample' ? $this->replies->active() : [],
            'seller_locale' => $this->sellerLocale((int) $check['listing_id']),
            'urls' => [
                'ad' => $check['listing'] === '' ? null : route('backoffice.moderation.show', $check['listing'], false),
                'confirm' => route('backoffice.moderation.checks.confirm', $id, false),
                'reverse' => route('backoffice.moderation.checks.reverse', $id, false),
                'list' => route('backoffice.moderation.checks.index', absolute: false),
            ],
        ]);
    }

    public function confirm(Request $request, int $id): RedirectResponse
    {
        $note = trim((string) $request->input('note', ''));

        return $this->decide($request, $id, 'confirmed', fn (int $staffId) => $this->checks->confirm($id, $staffId, $note === '' ? null : $note));
    }

    public function reverse(Request $request, int $id): RedirectResponse
    {
        $note = (string) $request->input('note', '');
        $rule = strtoupper(trim((string) $request->input('rule_code', '')));

        return $this->decide($request, $id, 'reversed', fn (int $staffId) => $this->checks->reverse($id, $staffId, $note, $rule === '' ? null : $rule));
    }

    /**
     * @param  Closure(int): void  $decision
     */
    private function decide(Request $request, int $id, string $outcome, Closure $decision): RedirectResponse
    {
        $check = $this->checks->find($id) ?? abort(404);
        $staff = CurrentStaff::of($request) ?? abort(403);

        try {
            $decision($staff->id);
        } catch (ApiException $e) {
            if (! in_array($e->errorCode, ['check_done', 'check_own_decision', 'listing_move_not_allowed'], true)) {
                throw $e;
            }

            return redirect()->route('backoffice.moderation.checks.show', $id)->with('status', ['tone' => 'error', 'message' => (string) __($e->getMessage(), $e->params)]);
        }

        return redirect()->route('backoffice.moderation.checks.index')
            ->with('status', ['tone' => 'success', 'message' => __("backoffice::moderation.checks.done.{$outcome}", ['title' => $check['title']])]);
    }

    /** The language of the ad's seller, for ready notes in it (K-L-04). */
    private function sellerLocale(int $listingId): string
    {
        $ad = $this->ads->findById($listingId);

        return ($ad === null ? null : $this->members->find($ad->sellerId))?->locale->value ?? 'en';
    }
}
