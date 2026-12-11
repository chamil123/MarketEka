<?php

declare(strict_types=1);

namespace App\Modules\BackOffice\Http\Controllers;

use App\Modules\BackOffice\Http\CurrentStaff;
use App\Modules\BackOffice\Http\DecisionSummary;
use App\Modules\Catalogue\Contracts\Markets;
use App\Modules\Identity\Contracts\Members;
use App\Modules\Listings\Contracts\ListingStates;
use App\Modules\Messaging\Contracts\Conversations;
use App\Modules\Trust\Contracts\LegalChannel;
use App\Modules\Trust\Contracts\LegalRequestKind;
use App\Modules\Trust\Contracts\LegalRequests;
use App\Modules\Trust\Contracts\LegalRequestStatus;
use App\Modules\Trust\Contracts\LegalTarget;
use App\Shared\Audit\Actor;
use App\Shared\Audit\AuditLog;
use App\Shared\Http\ApiException;
use App\Shared\I18n\Text;
use App\Shared\Privacy\DataRequest;
use App\Shared\Privacy\DataRequests;
use App\Shared\Retention\Retention;
use App\Shared\Table\TableQuery;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Requests from the police, a court or another authority (K-4-20, TRS-12; 09 §6 "legal holds"):
 * the register, open ones first by due date; one request with what it names, its hold, its
 * takedowns and copies, and its answer; and the takedown log. Only `legal.handle` (the super
 * administrator) reaches these pages. Every step is audited by Trust; downloading a copy needs a
 * reason, audited here.
 */
final class LegalRequestsController
{
    /** The steps that may meet a request in another state than the page showed. */
    private const array CONFLICTS = ['legal_request_closed', 'legal_target_done', 'listing_move_not_allowed', 'data_request_open'];

    public function __construct(
        private readonly LegalRequests $requests,
        private readonly DecisionSummary $summary,
        private readonly Markets $markets,
    ) {}

    public function index(Request $request): Response
    {
        $query = TableQuery::fromRequest($request, sortable: ['due_at', 'received_at'], filterable: ['status', 'kind'], defaultSort: 'due_at', defaultDirection: 'asc');

        return Inertia::render('legal-requests/Index', [
            'requests' => $this->requests->list($query)->map(fn (array $row): array => $this->row($row))->toArray(),
            'query' => $query->toArray(),
            'statuses' => LegalRequestStatus::values(),
            'kinds' => LegalRequestKind::values(),
            'hours' => array_combine(LegalRequestKind::values(), array_map(static fn (LegalRequestKind $kind): int => $kind->answerHours(), LegalRequestKind::cases())),
            'urls' => ['create' => route('backoffice.legal_requests.create', absolute: false), 'takedowns' => route('backoffice.legal_requests.takedowns', absolute: false)],
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('legal-requests/New', [
            'kinds' => LegalRequestKind::values(),
            'channels' => LegalChannel::values(),
            'hold_default' => CarbonImmutable::now($this->timezone())->addDays(max(1, (int) config('moderation.legal_requests.hold_days', 180)))->toDateString(),
            'today' => CarbonImmutable::now($this->timezone())->toDateString(),
            'urls' => ['store' => route('backoffice.legal_requests.store', absolute: false), 'list' => route('backoffice.legal_requests.index', absolute: false)],
        ]);
    }

    /** Enters a request as it came, with what it names (ids, one per line, in three lists). */
    public function store(Request $request): RedirectResponse
    {
        $staff = CurrentStaff::of($request) ?? abort(403);
        $targets = [];
        foreach (['members' => LegalTarget::Member, 'ads' => LegalTarget::Ad, 'conversations' => LegalTarget::Conversation] as $field => $type) {
            foreach (self::ids((string) $request->input($field, '')) as $reference) {
                $targets[] = ['type' => $type->value, 'reference' => $reference];
            }
        }

        $id = $this->requests->open([
            'kind' => (string) $request->input('kind', ''),
            'authority' => (string) $request->input('authority', ''),
            'reference' => (string) $request->input('reference', ''),
            'received_via' => (string) $request->input('received_via', ''),
            'received_at' => (string) $request->input('received_at', ''),
            'scope' => (string) $request->input('scope', ''),
            'hold_until' => $request->filled('hold_until') ? (string) $request->input('hold_until') : null,
            'targets' => $targets,
        ], $staff->id);

        return redirect()->route('backoffice.legal_requests.show', $id)->with('status', ['tone' => 'success', 'message' => __('backoffice::legal_requests.done.opened')]);
    }

    public function show(string $id, Members $members, ListingStates $ads, Conversations $conversations, DataRequests $copies): Response
    {
        $found = $this->requests->find($id) ?? abort(404);

        $targets = [];
        foreach ($found['targets'] as $target) {
            $targets[] = [...$target, ...$this->describe($target, $members, $ads, $conversations, $copies),
                'acted_at' => $target['acted_at'] === null ? null : $this->summary->time($target['acted_at']),
                'acted_by' => $this->summary->name($target['acted_by']),
                'urls' => [
                    'take_down' => route('backoffice.legal_requests.take_down', [$id, $target['id']], false),
                    'copy' => route('backoffice.legal_requests.copy', [$id, $target['id']], false),
                    'download' => route('backoffice.legal_requests.download', [$id, $target['id']], false),
                ],
            ];
        }

        return Inertia::render('legal-requests/Show', [
            'request' => [
                ...$this->row($found),
                'received_via' => $found['received_via'],
                'scope' => $found['scope'],
                'staff' => $this->summary->name($found['staff_id']),
                'handled_by' => $this->summary->name($found['handled_by']),
                'handled_at' => $found['handled_at'] === null ? null : $this->summary->time($found['handled_at']),
                'response_summary' => $found['response_summary'],
                'created_at' => $this->summary->time($found['created_at']),
                'hold_date' => $found['hold_until'] === null ? null : CarbonImmutable::parse($found['hold_until'])->setTimezone($this->timezone())->toDateString(),
                'targets' => $targets,
            ],
            'target_types' => LegalTarget::values(),
            'copy_days' => Retention::days('data_copies'),
            'today' => CarbonImmutable::now($this->timezone())->toDateString(),
            'urls' => [
                'list' => route('backoffice.legal_requests.index', absolute: false),
                'add' => route('backoffice.legal_requests.targets.store', $id, false),
                'hold' => route('backoffice.legal_requests.hold', $id, false),
                'release' => route('backoffice.legal_requests.release', $id, false),
                'close' => route('backoffice.legal_requests.close', $id, false),
            ],
        ]);
    }

    public function addTarget(Request $request, string $id): RedirectResponse
    {
        return $this->step($request, $id, 'target_added', fn (int $staffId) => $this->requests->addTarget($id, (string) $request->input('type', ''), (string) $request->input('reference', ''), $staffId));
    }

    public function hold(Request $request, string $id): RedirectResponse
    {
        return $this->step($request, $id, 'hold_set', fn (int $staffId) => $this->requests->hold($id, (string) $request->input('hold_until', ''), $staffId, (string) $request->input('reason', '')));
    }

    public function release(Request $request, string $id): RedirectResponse
    {
        return $this->step($request, $id, 'hold_released', fn (int $staffId) => $this->requests->release($id, $staffId, (string) $request->input('reason', '')));
    }

    /** Takes a named ad down under L01; the reason is the sentence the seller reads. */
    public function takeDown(Request $request, string $id, int $target): RedirectResponse
    {
        return $this->step($request, $id, 'taken_down', fn (int $staffId) => $this->requests->takeDown($id, $target, $staffId, (string) $request->input('reason', '')));
    }

    public function copy(Request $request, string $id, int $target): RedirectResponse
    {
        return $this->step($request, $id, 'copy_asked', fn (int $staffId) => $this->requests->disclose($id, $target, $staffId));
    }

    /** Answers or refuses the request, with what was given or why not. */
    public function close(Request $request, string $id): RedirectResponse
    {
        $outcome = LegalRequestStatus::tryFrom((string) $request->input('outcome'));
        if ($outcome === null || $outcome === LegalRequestStatus::Open) {
            throw ValidationException::withMessages(['outcome' => __('trust::errors.legal_closed')]);
        }

        return $this->step($request, $id, $outcome->value, fn (int $staffId) => $this->requests->close($id, $outcome, (string) $request->input('response_summary', ''), $staffId));
    }

    /** Downloading the copy for the authority is sensitive (12 §1.4): a reason, audited, then a link for a few minutes. */
    public function download(Request $request, string $id, int $target, AuditLog $audit, DataRequests $copies): HttpResponse
    {
        $staff = CurrentStaff::of($request) ?? abort(403);
        $copy = $this->copyOf($id, $target, $copies);
        if (! $copy->ready()) {
            return redirect()->route('backoffice.legal_requests.show', $id)->with('status', ['tone' => 'error', 'message' => __('privacy.export_expired')]);
        }
        $reason = Text::normalize((string) $request->input('reason', ''));
        if (Text::length($reason) < 10) {
            throw ValidationException::withMessages(['reason' => __('trust::errors.reason_required')]);
        }
        $audit->record('privacy.disclosure.downloaded', 'user', $copy->user_id, after: ['request' => $copy->public_id, 'legal_request' => $id], reason: $reason, actor: Actor::staff($staff->id));

        return Inertia::location(URL::temporarySignedRoute('backoffice.legal_requests.file', now()->addMinutes(5), ['id' => $id, 'target' => $target], absolute: false));
    }

    /** The file itself, behind a link that lasts a few minutes (`download`). */
    public function file(string $id, int $target, DataRequests $copies): StreamedResponse
    {
        try {
            return $copies->download($this->copyOf($id, $target, $copies));
        } catch (ApiException) {
            abort(410);
        }
    }

    /** The takedown log: every ad taken down under a legal request, the latest first. */
    public function takedowns(Request $request): Response
    {
        $query = TableQuery::fromRequest($request, defaultDirection: 'desc');

        return Inertia::render('legal-requests/Takedowns', [
            'takedowns' => $this->requests->takedowns($query)->map(fn (array $row): array => [
                ...$row,
                'acted_at' => $this->summary->time($row['acted_at']),
                'by' => $this->summary->name($row['acted_by']),
                'ad_url' => route('backoffice.moderation.show', $row['ad'], false),
                'request_url' => route('backoffice.legal_requests.show', $row['request'], false),
            ])->toArray(),
            'query' => $query->toArray(),
            'urls' => ['list' => route('backoffice.legal_requests.index', absolute: false)],
        ]);
    }

    /**
     * @param  Closure(int): mixed  $step
     */
    private function step(Request $request, string $id, string $done, Closure $step): RedirectResponse
    {
        $staff = CurrentStaff::of($request) ?? abort(403);
        try {
            $step($staff->id);
        } catch (ApiException $e) {
            if ($e->errorCode === 'not_found') {
                abort(404);
            }
            if (! in_array($e->errorCode, self::CONFLICTS, true)) {
                throw $e;
            }

            return redirect()->route('backoffice.legal_requests.show', $id)->with('status', ['tone' => 'error', 'message' => (string) __($e->getMessage(), $e->params)]);
        }

        return redirect()->route('backoffice.legal_requests.show', $id)->with('status', ['tone' => 'success', 'message' => __("backoffice::legal_requests.done.{$done}")]);
    }

    /** The copy prepared for a named member of this request. */
    private function copyOf(string $id, int $target, DataRequests $copies): DataRequest
    {
        $found = $this->requests->find($id) ?? abort(404);
        foreach ($found['targets'] as $named) {
            if ($named['id'] === $target && $named['copy'] !== null) {
                return $copies->find($named['copy']) ?? abort(404);
            }
        }
        abort(404);
    }

    /**
     * Who or what a target is, for the page: a name and a link, the ad's state, the copy's state.
     *
     * @param  array{id: int, type: string, target_id: int, reference: string, acted_at: string|null, acted_by: int|null, copy: string|null}  $target
     * @return array{label: string|null, url: string|null, status: string|null, parties: array{buyer: string|null, seller: string|null}|null, copy_state: array{ready: bool, preparing: bool, bytes: int|null, expires_at: string|null}|null}
     */
    private function describe(array $target, Members $members, ListingStates $ads, Conversations $conversations, DataRequests $copies): array
    {
        $none = ['label' => null, 'url' => null, 'status' => null, 'parties' => null, 'copy_state' => null];

        return [...$none, ...match (LegalTarget::from($target['type'])) {
            LegalTarget::Member => $this->member($target, $members, $copies),
            LegalTarget::Ad => self::ad($target['target_id'], $ads),
            LegalTarget::Conversation => self::conversation($target['target_id'], $members, $conversations),
        }];
    }

    /**
     * @param  array{target_id: int, copy: string|null}  $target
     * @return array{label: string|null, url: string|null, status: string|null, copy_state: array{ready: bool, preparing: bool, bytes: int|null, expires_at: string|null}|null}
     */
    private function member(array $target, Members $members, DataRequests $copies): array
    {
        $member = $members->find($target['target_id']);
        $copy = $target['copy'] === null ? null : $copies->find($target['copy']);

        return [
            'label' => $member?->displayName,
            'url' => $member === null ? null : route('backoffice.members.show', $member->publicId, false),
            'status' => $member?->status->value,
            'copy_state' => $copy === null ? null : [
                'ready' => $copy->ready(),
                'preparing' => $copy->completed_at === null,
                'bytes' => $copy->file_bytes,
                'expires_at' => $copy->file_expires_at === null ? null : $this->summary->time($copy->file_expires_at->toIso8601ZuluString()),
            ],
        ];
    }

    /** @return array{label: string|null, url: string|null, status: string|null} */
    private static function ad(int $listingId, ListingStates $ads): array
    {
        $ad = $ads->findById($listingId);

        return [
            'label' => $ad === null || $ad->title === '' ? null : $ad->title,
            'url' => $ad === null ? null : route('backoffice.moderation.show', $ad->publicId, false),
            'status' => $ad?->status->value,
        ];
    }

    /** @return array{parties: array{buyer: string|null, seller: string|null}|null} */
    private static function conversation(int $conversationId, Members $members, Conversations $conversations): array
    {
        $parties = $conversations->find($conversationId);
        $name = static function (int $memberId) use ($members): ?string {
            $member = $members->find($memberId);

            return $member === null ? null : ($member->displayName ?? $member->publicId);
        };

        return ['parties' => $parties === null ? null : ['buyer' => $name($parties->buyerId), 'seller' => $name($parties->sellerId)]];
    }

    /**
     * @param  array{id: string, kind: string, authority: string, reference: string, status: string, received_at: string, due_at: string, overdue: bool, hold_until: string|null, held: bool}  $row
     * @return array<string, mixed>
     */
    private function row(array $row): array
    {
        return [
            ...$row,
            'received_at' => $this->summary->time($row['received_at']),
            'due_at' => $this->summary->time($row['due_at']),
            'hold_until' => $row['hold_until'] === null ? null : $this->summary->time($row['hold_until']),
            'url' => route('backoffice.legal_requests.show', $row['id'], false),
        ];
    }

    /** @return list<string> the ids in a list typed or pasted by staff: one per line, or separated by commas or spaces */
    private static function ids(string $text): array
    {
        $ids = preg_split('/[\s,;]+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY);

        return array_values(array_unique($ids === false ? [] : $ids));
    }

    private function timezone(): string
    {
        return $this->markets->default()->timezone;
    }
}
