<?php

declare(strict_types=1);

namespace App\Modules\BackOffice\Http\Controllers;

use App\Modules\BackOffice\Http\CurrentStaff;
use App\Modules\BackOffice\Http\DecisionSummary;
use App\Modules\Catalogue\Contracts\CannedReplies;
use App\Modules\Catalogue\Contracts\RuleCodeData;
use App\Modules\Catalogue\Contracts\RuleCodes;
use App\Modules\Identity\Contracts\MemberData;
use App\Modules\Identity\Contracts\Members;
use App\Modules\Identity\Contracts\StaffMember;
use App\Modules\Identity\Contracts\StaffPermission;
use App\Modules\Listings\Contracts\ListingStates;
use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Messaging\Contracts\Conversations;
use App\Modules\Messaging\Contracts\TranscriptMessage;
use App\Modules\Trust\Contracts\ReportDesk;
use App\Modules\Trust\Contracts\ReportReason;
use App\Modules\Trust\Contracts\ReportTarget;
use App\Modules\Trust\Contracts\Sanctions;
use App\Shared\Audit\Actor;
use App\Shared\Audit\ActorType;
use App\Shared\Audit\AuditLog;
use App\Shared\Http\ApiException;
use App\Shared\I18n\Locale;
use App\Shared\I18n\Script;
use App\Shared\Money\Money;
use App\Shared\Money\MoneyFormatter;
use App\Shared\Table\TableQuery;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Members' reports (K-4-08, TRS-01; data/policy MODERATION.md §2): one row per thing reported
 * (a conversation or an ad, about one member), severe reasons first, then the longest waiting.
 *
 * A report shows what was reported, as it is: the conversation's messages (the latest 300), or the
 * ad with a link to its console. With them, every report on it, the member reported with their
 * strikes and the reports against them, and links to their page (warn, suspend, ban). Opening a
 * report is audited: it shows members' private messages (12).
 *
 * Decisions go through Trust's ReportDesk and close every open report of the case: no rule
 * broken; action taken under a rule; or, for an ad, remove it with a rule and a sentence for the
 * seller (that also needs ads.moderate). Reporters are told whether action was taken, never what.
 * Nobody here changes what an ad or a message says.
 */
final class ReportsController
{
    public function __construct(
        private readonly ReportDesk $desk,
        private readonly Conversations $conversations,
        private readonly ListingStates $ads,
        private readonly Members $members,
        private readonly Sanctions $sanctions,
        private readonly RuleCodes $rules,
        private readonly DecisionSummary $summary,
        private readonly AuditLog $audit,
        private readonly CannedReplies $replies,
    ) {}

    public function index(Request $request): Response
    {
        $query = TableQuery::fromRequest($request, sortable: ['priority', 'first_at', 'reports'], filterable: ['target'], defaultSort: 'priority', defaultDirection: 'asc');
        $locale = Locale::current();
        $rows = $this->desk->waitingList($query)->map(function (array $row) use ($locale): array {
            $target = ReportTarget::from($row['target']);

            return [
                'id' => $row['id'],
                'target' => $row['target'],
                'about' => $this->about($target, $row['target_id']),
                'member' => $this->name($row['subject_id']),
                'reasons' => array_map(static fn (string $reason): string => ReportReason::tryFrom($reason)?->label($locale, $target) ?? $reason, $row['reasons']),
                'reports' => $row['reports'],
                'severe' => $row['severe'],
                'first_at' => $this->summary->time($row['first_at']),
                'url' => route('backoffice.moderation.reports.show', $row['id'], false),
            ];
        });

        return Inertia::render('moderation/Reports', [
            'reports' => $rows->toArray(),
            'query' => $query->toArray(),
            'targets' => array_map(static fn (ReportTarget $target): string => $target->value, ReportTarget::cases()),
            'urls' => ['queue' => route('backoffice.moderation.index', absolute: false)],
        ]);
    }

    public function show(Request $request, string $id): Response
    {
        $case = $this->desk->find($id) ?? abort(404);
        $staff = CurrentStaff::of($request) ?? abort(403);
        $locale = Locale::current();
        $target = ReportTarget::from($case['target']);
        // Staff read members' private messages here: each opening is recorded (12).
        $this->audit->record('trust.report.viewed', 'report', $case['id'], actor: Actor::staff($staff->id));

        $ad = $target === ReportTarget::Ad ? $this->ads->findById($case['target_id']) : null;
        $removable = $ad !== null && $ad->status->canMoveTo(ListingStatus::Removed, ActorType::Staff);

        return Inertia::render('moderation/Report', [
            'report' => [
                'id' => $case['id'],
                'target' => $case['target'],
                'open' => $case['open'],
                'reports' => array_map(fn (array $report): array => [
                    'id' => $report['id'],
                    'reason' => ReportReason::tryFrom($report['reason'])?->label($locale, $target) ?? $report['reason'],
                    'severe' => ReportReason::tryFrom($report['reason'])?->severe() === true,
                    'details' => $report['details'],
                    'details_lang' => self::lang($report['details_script']),
                    'status' => $report['status'],
                    'rule_code' => $report['rule_code'],
                    'outcome_note' => $report['outcome_note'],
                    // A conversation's message the report points at (its id in `conversation.messages`), or null.
                    'message' => $report['message'],
                    'handled_by' => $this->summary->name($report['handled_by']),
                    'handled_at' => $report['handled_at'] === null ? null : $this->summary->time($report['handled_at']),
                    'created_at' => $this->summary->time($report['created_at']),
                    'reporter' => $this->member($report['reporter_id'], $staff),
                ], $case['reports']),
            ],
            'subject' => [
                ...$this->member($case['subject_id'], $staff),
                'strikes' => $this->sanctions->strikes($case['subject_id'])->count(),
                'against' => $this->desk->against($case['subject_id']),
            ],
            // Ready notes for the seller when the ad is removed from here (K-L-04), and the seller's language.
            'replies' => $removable ? $this->replies->active() : [],
            'seller_locale' => $this->members->find($case['subject_id'])?->locale->value ?? 'en',
            'conversation' => $target === ReportTarget::Conversation ? $this->conversation($case['target_id'], $case['subject_id'], array_values(array_filter(array_column($case['reports'], 'message'))), (string) $case['id']) : null,
            'ad' => $target === ReportTarget::Ad ? [
                'title' => $ad->title ?? '',
                'status' => $ad?->status->value,
                'url' => $ad !== null && $staff->can(StaffPermission::AdsView) ? route('backoffice.moderation.show', $ad->publicId, false) : null,
            ] : null,
            // An action names the rule that was broken; a removal, one for what cannot be published.
            'rules' => [
                'action' => self::rules($this->rules->all(), $locale),
                'remove' => self::rules(array_filter($this->rules->all(), static fn (RuleCodeData $rule): bool => $rule->removes()), $locale),
            ],
            'can' => [
                'decide' => $case['open'],
                'remove' => $case['open'] && $removable && $staff->can(StaffPermission::AdsModerate),
            ],
            'urls' => [
                'list' => route('backoffice.moderation.reports.index', absolute: false),
                'dismiss' => route('backoffice.moderation.reports.dismiss', $case['id'], false),
                'action' => route('backoffice.moderation.reports.action', $case['id'], false),
                'remove' => route('backoffice.moderation.reports.remove', $case['id'], false),
            ],
        ]);
    }

    public function dismiss(Request $request, string $id): RedirectResponse
    {
        return $this->decide($request, $id, 'dismissed', fn (int $staffId): int => $this->desk->dismiss($id, $staffId, self::text($request, 'note')));
    }

    public function action(Request $request, string $id): RedirectResponse
    {
        return $this->decide($request, $id, 'actioned', fn (int $staffId): int => $this->desk->action($id, $staffId, (string) self::text($request, 'rule_code'), self::text($request, 'note')));
    }

    public function remove(Request $request, string $id): RedirectResponse
    {
        abort_unless(CurrentStaff::of($request)?->can(StaffPermission::AdsModerate) === true, 403);

        return $this->decide($request, $id, 'removed', fn (int $staffId): int => $this->desk->removeAd($id, $staffId, (string) self::text($request, 'rule_code'), (string) self::text($request, 'reason'), self::text($request, 'note')));
    }

    /**
     * @param  Closure(int): int  $decision  returns how many reports it closed
     */
    private function decide(Request $request, string $id, string $outcome, Closure $decision): RedirectResponse
    {
        $this->desk->find($id) ?? abort(404);
        $staff = CurrentStaff::of($request) ?? abort(403);

        try {
            $closed = $decision($staff->id);
        } catch (ApiException $e) {
            if (! in_array($e->errorCode, ['report_decided', 'listing_move_not_allowed'], true)) {
                throw $e;
            }

            return redirect()->route('backoffice.moderation.reports.show', $id)->with('status', ['tone' => 'error', 'message' => (string) __($e->getMessage(), $e->params)]);
        }

        return redirect()->route('backoffice.moderation.reports.index')
            ->with('status', ['tone' => 'success', 'message' => trans_choice("backoffice::moderation.reports.done.{$outcome}", $closed, ['count' => $closed])]);
    }

    /**
     * The conversation's latest messages, oldest first, each marked as written by the member
     * reported or by the other side, and as reported on its own (K-4-08). A reported message older
     * than the latest ones comes first, under `earlier`.
     *
     * @param  list<string>  $reported  the ids of messages reports point at
     * @return array{title: string, ad_url: string|null, messages: list<array{id: string, by_member: bool, reported: bool, name: string, text: string, lang: string|null, warnings: list<string>, at: string}>, earlier: list<array{id: string, by_member: bool, reported: bool, name: string, text: string, lang: string|null, warnings: list<string>, at: string}>, limit: int, cut: bool}|null
     */
    private function conversation(int $conversationId, int $subjectId, array $reported = [], string $caseId = ''): ?array
    {
        $parties = $this->conversations->find($conversationId);
        if ($parties === null) {
            return null;
        }
        $ad = $this->ads->findById($parties->listingId);
        $names = [$parties->buyerId => $this->name($parties->buyerId), $parties->sellerId => $this->name($parties->sellerId)];
        $messages = $this->conversations->transcript($conversationId, ReportDesk::TRANSCRIPT);
        $shown = array_map(static fn (TranscriptMessage $message): string => $message->publicId, $messages);
        $earlier = [];
        foreach (array_unique($reported) as $id) {
            $message = in_array($id, $shown, true) ? null : $this->conversations->message($conversationId, $id);
            if ($message !== null) {
                $earlier[] = $message;
            }
        }
        $row = fn (TranscriptMessage $message): array => [
            'id' => $message->publicId,
            'by_member' => $message->senderId === $subjectId,
            'reported' => in_array($message->publicId, $reported, true),
            'name' => $names[$message->senderId] ?? '',
            // An offer or its answer (K-5-13) has no words: what it was, in the staff member's language.
            'text' => $message->offer === null ? $message->body : (string) __('backoffice::moderation.reports.conversation.'.$message->offer, [
                'amount' => MoneyFormatter::format(Money::ofMinor((int) $message->amountMinor, (string) $message->currency), Locale::current()),
            ]),
            // A photo sent in the conversation (K-5-12): its address for staff, on this case only.
            'image_url' => $message->image && $caseId !== '' ? route('backoffice.moderation.reports.photo', [$caseId, $message->publicId], false) : null,
            'lang' => self::lang($message->script),
            'warnings' => $message->warnings,
            'at' => $this->summary->time($message->sentAt->toIso8601ZuluString()),
        ];

        return [
            'title' => $ad->title ?? '',
            'ad_url' => $ad === null ? null : route('backoffice.moderation.show', $ad->publicId, false),
            'messages' => array_map($row, $messages),
            'earlier' => array_map($row, $earlier),
            'limit' => ReportDesk::TRANSCRIPT,
            'cut' => count($messages) >= ReportDesk::TRANSCRIPT,
        ];
    }

    /**
     * A photo sent in the reported conversation (K-5-12): private, never cached, for staff who
     * handle reports, and only through the case that reports its conversation.
     */
    public function photo(string $id, string $message): HttpResponse
    {
        $case = $this->desk->find($id) ?? abort(404);
        if (ReportTarget::from($case['target']) !== ReportTarget::Conversation) {
            abort(404);
        }
        $bytes = $this->conversations->image((int) $case['target_id'], $message) ?? abort(404);

        return response($bytes, 200, [
            'Content-Type' => 'image/webp',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Disposition' => 'inline',
        ]);
    }

    /** What a case is about, in the list: the ad's title (of the conversation's ad, for a conversation), or the member's name. */
    private function about(ReportTarget $target, int $targetId): string
    {
        if ($target === ReportTarget::Member) {
            return $this->name($targetId);
        }
        $listingId = $target === ReportTarget::Ad ? $targetId : $this->conversations->find($targetId)?->listingId;

        return $listingId === null ? '' : ($this->ads->findById($listingId)->title ?? '');
    }

    /**
     * A member as staff see them here: their name, status, and their page for staff who may open it.
     *
     * @return array{name: string, status: string|null, url: string|null}
     */
    private function member(int $memberId, StaffMember $staff): array
    {
        $member = $this->members->find($memberId);

        return [
            'name' => self::nameOf($member, $memberId),
            'status' => $member?->status->value,
            'url' => $member !== null && $staff->can(StaffPermission::UsersView) ? route('backoffice.members.show', $member->publicId, false) : null,
        ];
    }

    /** A member's name, or their public id when they gave none. */
    private function name(int $memberId): string
    {
        return self::nameOf($this->members->find($memberId), $memberId);
    }

    private static function nameOf(?MemberData $member, int $memberId): string
    {
        return $member->displayName ?? ($member === null ? "#{$memberId}" : $member->publicId);
    }

    /**
     * @param  array<RuleCodeData>  $rules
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

    /** The language a member wrote in, for the text's `lang`, when it is one of ours. */
    private static function lang(?string $script): ?string
    {
        return $script === null ? null : Script::tryFrom($script)?->locale()?->value;
    }

    private static function text(Request $request, string $key): ?string
    {
        $value = $request->input($key);

        return is_string($value) ? $value : null;
    }
}
