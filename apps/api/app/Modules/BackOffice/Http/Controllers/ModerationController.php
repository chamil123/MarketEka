<?php

declare(strict_types=1);

namespace App\Modules\BackOffice\Http\Controllers;

use App\Modules\BackOffice\Http\CurrentStaff;
use App\Modules\BackOffice\Http\LocalTimes;
use App\Modules\BackOffice\Http\SellerRiskView;
use App\Modules\Catalogue\Contracts\CannedReplies;
use App\Modules\Catalogue\Contracts\RuleCodeData;
use App\Modules\Catalogue\Contracts\RuleCodes;
use App\Modules\Identity\Contracts\StaffPermission;
use App\Modules\Listings\Contracts\ListingReview;
use App\Modules\Listings\Contracts\ReviewQueue;
use App\Modules\Trust\Contracts\Appeals;
use App\Modules\Trust\Contracts\DecisionChecks;
use App\Modules\Trust\Contracts\Moderation;
use App\Modules\Trust\Contracts\ReportDesk;
use App\Modules\Trust\Contracts\RiskRule;
use App\Modules\Trust\Contracts\RiskSignal;
use App\Modules\Trust\Contracts\RiskSignals;
use App\Modules\Trust\Contracts\Sanctions;
use App\Shared\Http\ApiException;
use App\Shared\I18n\Locale;
use App\Shared\Money\Money;
use App\Shared\Money\MoneyFormatter;
use App\Shared\Table\TableQuery;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The moderation queue and console (K-2-19, K-2-20, first part): ads waiting for review in the
 * order of work (high risk, new sellers, the rest, each the longest waiting first: K-2-17), and
 * one ad as buyers will see it, with why the risk rules held it and its seller's history. Moderators
 * approve it, return it with a rule the seller can fix, or remove it with a rule, then go on to
 * the next. There are no edit controls (BR6); every decision goes through Trust's Moderation,
 * which records it (with an internal note) and moves the ad through Listings' status machine,
 * which keeps the history and writes the audit log.
 */
final class ModerationController
{
    /** Longest internal note, in characters. */
    private const int INTERNAL_NOTE_MAX = 1000;

    public function __construct(
        private readonly ListingReview $review,
        private readonly Moderation $moderation,
        private readonly Appeals $appeals,
        private readonly DecisionChecks $checks,
        private readonly RuleCodes $rules,
        private readonly RiskSignals $signals,
        private readonly Sanctions $sanctions,
        private readonly LocalTimes $times,
        private readonly ReportDesk $reports,
        private readonly CannedReplies $replies,
        private readonly SellerRiskView $sellerRisk,
    ) {}

    public function index(Request $request): Response
    {
        $query = TableQuery::fromRequest($request, sortable: ['priority', 'submitted_at', 'price'], filterable: ['queue'], defaultSort: 'priority', defaultDirection: 'asc');
        $locale = Locale::current();
        $next = $this->review->next();

        return Inertia::render('moderation/Index', [
            'ads' => $this->review->queue($query, $locale)->map(fn (array $row): array => [
                ...$row,
                'price' => $row['price_minor'] === null ? null : MoneyFormatter::format(Money::ofMinor($row['price_minor'], $row['currency']), $locale),
                'submitted_at' => $row['submitted_at'] === null ? null : $this->times->dateTime(CarbonImmutable::parse($row['submitted_at'])),
                'waited' => $row['submitted_at'] === null ? null : self::waited(CarbonImmutable::parse($row['submitted_at'])),
                'url' => route('backoffice.moderation.show', $row['id'], false),
            ])->toArray(),
            'query' => $query->toArray(),
            'queues' => ReviewQueue::values(),
            'waiting' => $this->review->waiting(),
            'next' => $next === null ? null : route('backoffice.moderation.show', $next, false),
            // The other queues of MODERATION.md §2 (K-2-19).
            'other' => [
                'appeals' => ['count' => $this->appeals->waiting(), 'url' => route('backoffice.moderation.appeals.index', absolute: false)],
                'checks' => ['count' => $this->checks->waiting(), 'url' => route('backoffice.moderation.checks.index', absolute: false)],
                // Members' reports (K-4-08), for staff who handle them.
                'reports' => CurrentStaff::of($request)?->can(StaffPermission::ReportsHandle) === true
                    ? ['count' => $this->reports->waiting(), 'url' => route('backoffice.moderation.reports.index', absolute: false)]
                    : null,
            ],
        ]);
    }

    public function show(Request $request, string $id): Response
    {
        $locale = Locale::current();
        $ad = $this->review->review($id, $locale) ?? abort(404);
        $next = $this->review->next($id);
        $time = fn (?string $iso): ?string => $iso === null ? null : $this->times->dateTime(CarbonImmutable::parse($iso));
        $sent = $ad['submitted_at'] === null ? null : CarbonImmutable::parse($ad['submitted_at']);
        // The risk events point at the ad by its sequential id, which the page never needs (12).
        $listingId = $ad['listing_id'];
        unset($ad['listing_id']);

        return Inertia::render('moderation/Review', [
            'risk' => [
                'checked' => $ad['review_queue'] !== null,
                'signals' => $ad['status'] === 'pending_review' ? array_map(fn (RiskSignal $signal): array => $this->signal($signal, $locale), $this->signals->of($listingId, $sent)) : [],
            ],
            'ad' => [
                ...$ad,
                'price' => $ad['price'] === null ? null : MoneyFormatter::format(Money::ofMinor($ad['price']['amount_minor'], $ad['price']['currency']), $locale),
                'submitted_at' => $time($ad['submitted_at']),
                'waited' => $ad['submitted_at'] === null ? null : self::waited(CarbonImmutable::parse($ad['submitted_at'])),
                'history' => array_map(static fn (array $change): array => [...$change, 'at' => $time($change['at'])], $ad['history']),
                'seller' => [
                    ...$ad['seller'],
                    'since' => $time($ad['seller']['since']),
                    'decisions' => array_map(static fn (array $decision): array => [...$decision, 'at' => $time($decision['at'])], $ad['seller']['decisions']),
                    // K-2-21: their strikes now, and their member page for staff who may open it.
                    'strikes' => $this->sanctions->strikes($ad['seller']['id'])->count(),
                    // K-7-10: the seller's risk score from plain rules, with the lines that made it.
                    'risk' => $this->sellerRisk->of($ad['seller']['id']),
                    'member_url' => CurrentStaff::of($request)?->can(StaffPermission::UsersView) === true && $ad['seller']['public_id'] !== '' ? route('backoffice.members.show', $ad['seller']['public_id'], false) : null,
                ],
            ],
            // The rules each decision may name, with the texts the seller will read (here in the staff member's language).
            'rules' => [
                'return' => self::rules(array_filter($this->rules->all(), static fn (RuleCodeData $rule): bool => $rule->returns()), $locale),
                'remove' => self::rules(array_filter($this->rules->all(), static fn (RuleCodeData $rule): bool => $rule->removes()), $locale),
            ],
            // Ready notes to the seller in the three languages (K-L-04): the seller reads one in their own.
            'replies' => $this->replies->active(),
            'can_decide' => $ad['status'] === 'pending_review' && CurrentStaff::of($request)?->can(StaffPermission::AdsModerate) === true,
            'waiting' => $this->review->waiting(),
            'urls' => [
                'approve' => route('backoffice.moderation.approve', $id, false),
                'return' => route('backoffice.moderation.return', $id, false),
                'remove' => route('backoffice.moderation.remove', $id, false),
                'queue' => route('backoffice.moderation.index', absolute: false),
                'next' => $next === null ? null : route('backoffice.moderation.show', $next, false),
            ],
        ]);
    }

    public function approve(Request $request, string $id): RedirectResponse
    {
        $internal = self::internalNote($request);

        return $this->decide($request, $id, 'approved', fn (int $staffId) => $this->moderation->approve($id, $staffId, $internal));
    }

    /** Returns the ad to its seller to fix, with a rule they can fix and a note (BR7). */
    public function sendBack(Request $request, string $id): RedirectResponse
    {
        [$rule, $reason] = self::decisionInput($request);
        $internal = self::internalNote($request);

        return $this->decide($request, $id, 'returned', fn (int $staffId) => $this->moderation->returnToSeller($id, $staffId, $rule, $reason, $internal));
    }

    public function remove(Request $request, string $id): RedirectResponse
    {
        [$rule, $reason] = self::decisionInput($request);
        $internal = self::internalNote($request);

        return $this->decide($request, $id, 'removed', fn (int $staffId) => $this->moderation->remove($id, $staffId, $rule, $reason, $internal));
    }

    /** A note for staff only (K-2-19), never shown to the seller; empty: none. */
    private static function internalNote(Request $request): ?string
    {
        $request->validate(['internal_note' => ['nullable', 'string', 'max:'.self::INTERNAL_NOTE_MAX]], attributes: ['internal_note' => __('backoffice::moderation.decide.internal_note')]);
        $note = trim((string) $request->input('internal_note', ''));

        return $note === '' ? null : $note;
    }

    /**
     * Makes the decision, then opens the next ad waiting (or the queue when none is left). An ad
     * another moderator decided first is not decided twice.
     *
     * @param  Closure(int): void  $decision
     */
    private function decide(Request $request, string $id, string $outcome, Closure $decision): RedirectResponse
    {
        $ad = $this->review->review($id, Locale::current()) ?? abort(404);
        $staff = CurrentStaff::of($request) ?? abort(403);

        try {
            $decision($staff->id);
        } catch (ApiException $e) {
            if ($e->errorCode !== 'listing_move_not_allowed') {
                throw $e;
            }

            return redirect()->route('backoffice.moderation.show', $id)->with('status', ['tone' => 'error', 'message' => __('backoffice::moderation.already_decided')]);
        }

        $next = $this->review->next($id);
        $message = __("backoffice::moderation.done.{$outcome}", ['title' => $ad['title']]);

        return ($next === null ? redirect()->route('backoffice.moderation.index') : redirect()->route('backoffice.moderation.show', $next))
            ->with('status', ['tone' => 'success', 'message' => $message]);
    }

    /**
     * The rule and the note to the seller, as typed. Listings checks them (a published rule that fits, a full sentence).
     *
     * @return array{0: string, 1: string}
     */
    private static function decisionInput(Request $request): array
    {
        return [strtoupper(trim((string) $request->input('rule_code', ''))), trim((string) $request->input('reason', ''))];
    }

    /**
     * @param  array<int, RuleCodeData>  $rules
     * @return list<array{code: string, group: string, title: string, explanation: string, fix_hint: string|null, severity: string}>
     */
    private static function rules(array $rules, Locale $locale): array
    {
        return array_values(array_map(static fn (RuleCodeData $rule): array => [
            'code' => $rule->code,
            'group' => $rule->groupName($locale),
            'title' => $rule->title($locale),
            'explanation' => $rule->explanation($locale),
            'fix_hint' => $rule->fixHint($locale),
            'severity' => $rule->severity->value,
        ], $rules));
    }

    /**
     * A risk rule that fired, as a sentence for the moderator, with the published rule it hints at.
     *
     * @return array{rule: string, text: string, code: string|null, code_title: string|null, links: list<array{label: string, url: string}>}
     */
    private function signal(RiskSignal $signal, Locale $locale): array
    {
        $detail = $signal->detail;
        $field = (string) __('backoffice::moderation.risk.fields.'.((string) ($detail['field'] ?? 'description')));
        $money = static fn (mixed $minor): string => MoneyFormatter::format(Money::ofMinor((int) $minor, (string) ($detail['currency'] ?? 'LKR')), $locale);

        $text = match ($signal->rule) {
            RiskRule::ScreeningTerm, RiskRule::ContactInText, RiskRule::LinkInText => __("backoffice::moderation.risk.found.{$signal->rule->value}", ['field' => $field, 'match' => (string) ($detail['match'] ?? '')]),
            RiskRule::PriceOutsideRange => __('backoffice::moderation.risk.found.price_outside_range', [
                'price' => $money($detail['price_minor'] ?? 0),
                'range' => match (true) {
                    ($detail['min_minor'] ?? null) !== null && ($detail['max_minor'] ?? null) !== null => __('backoffice::moderation.risk.range.between', ['min' => $money($detail['min_minor']), 'max' => $money($detail['max_minor'])]),
                    ($detail['min_minor'] ?? null) !== null => __('backoffice::moderation.risk.range.from', ['min' => $money($detail['min_minor'])]),
                    default => __('backoffice::moderation.risk.range.to', ['max' => $money($detail['max_minor'] ?? 0)]),
                },
            ]),
            RiskRule::Burst => __('backoffice::moderation.risk.found.burst', ['count' => (int) ($detail['count'] ?? 0), 'minutes' => (int) ($detail['minutes'] ?? 0)]),
            RiskRule::EarlierRemoval => __('backoffice::moderation.risk.found.earlier_removal', ['count' => (int) ($detail['count'] ?? 0), 'days' => (int) ($detail['days'] ?? 0)]),
            RiskRule::NewSeller => match (true) {
                ($detail['reason'] ?? null) === 'first_ad' => __('backoffice::moderation.risk.found.first_ad'),
                ($detail['days'] ?? null) === null => __('backoffice::moderation.risk.found.new_account_unknown'),
                default => __('backoffice::moderation.risk.found.new_account', ['days' => (int) $detail['days']]),
            },
            RiskRule::PhotoReused => trim(((string) __('backoffice::moderation.risk.found.photo_reused', [
                'photos' => (int) ($detail['photos'] ?? 0), 'ads' => (int) ($detail['ads'] ?? 0),
                'accounts' => (int) ($detail['accounts'] ?? 0), 'days' => (int) ($detail['days'] ?? 0),
            ])).' '.((int) ($detail['removed'] ?? 0) > 0 ? (string) __('backoffice::moderation.risk.found.photo_reused_removed', ['count' => (int) $detail['removed']]) : '')),
        };
        // K-7-07: the other ads a photo was found on, to open beside this one.
        $examples = $signal->rule === RiskRule::PhotoReused ? array_values(array_filter(explode(',', (string) ($detail['examples'] ?? '')))) : [];
        $rule = $signal->ruleCode === null ? null : $this->rules->find($signal->ruleCode);

        return [
            'rule' => $signal->rule->value,
            'text' => (string) $text,
            'code' => $rule?->code,
            'code_title' => $rule?->title($locale),
            'links' => array_map(static fn (string $id, int $index): array => [
                'label' => (string) __('backoffice::moderation.risk.found.photo_reused_open', ['number' => $index + 1]),
                'url' => route('backoffice.moderation.show', $id, false),
            ], $examples, array_keys($examples)),
        ];
    }

    /** How long an ad has waited, in the staff member's language: "25 min", "3 h 10 min", "2 d". */
    private static function waited(CarbonImmutable $since): string
    {
        $minutes = max(0, (int) $since->diffInMinutes(now()));
        if ($minutes < 60) {
            return (string) __('backoffice::moderation.waited.minutes', ['count' => $minutes]);
        }
        if ($minutes < 24 * 60) {
            return (string) __('backoffice::moderation.waited.hours', ['hours' => intdiv($minutes, 60), 'minutes' => $minutes % 60]);
        }

        return (string) __('backoffice::moderation.waited.days', ['count' => intdiv($minutes, 24 * 60)]);
    }
}
