<?php

declare(strict_types=1);

namespace App\Modules\BackOffice\Http\Controllers;

use App\Modules\BackOffice\Http\CurrentStaff;
use App\Modules\BackOffice\Http\DecisionSummary;
use App\Modules\Identity\Contracts\MemberDirectory;
use App\Modules\Identity\Contracts\Members;
use App\Shared\Audit\Actor;
use App\Shared\Audit\AuditLog;
use App\Shared\Http\ApiException;
use App\Shared\I18n\Locale;
use App\Shared\I18n\Text;
use App\Shared\Privacy\DataRequest;
use App\Shared\Privacy\DataRequests;
use App\Shared\Privacy\DataRequestStatus;
use App\Shared\Privacy\DataRequestType;
use App\Shared\Retention\Holds;
use App\Shared\Retention\Retention;
use App\Shared\Table\TableQuery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The data-request tracker (K-4-18; 09 §6 "data requests (export, delete)", 12 §3 "tracked with a
 * due date"): every member's request for a copy of their data or to close their account, open ones
 * first by due date. Staff enter requests that came by email or letter, saying how; and download a
 * copy to hand over, with a reason. Both are audited. Staff never see a member's data here otherwise.
 */
final class DataRequestsController
{
    /** @var list<int>|null the members a legal hold keeps, read once a page */
    private ?array $heldMembers = null;

    public function __construct(
        private readonly DataRequests $requests,
        private readonly Members $members,
        private readonly DecisionSummary $summary,
        private readonly Holds $holds,
    ) {}

    public function index(Request $request): Response
    {
        $query = TableQuery::fromRequest($request, sortable: ['due_at', 'created_at'], filterable: ['status', 'type'], defaultSort: 'due_at', defaultDirection: 'asc');

        return Inertia::render('privacy/Index', [
            'requests' => $this->requests->list($query)->map(fn (DataRequest $row): array => $this->row($row))->toArray(),
            'query' => $query->toArray(),
            'statuses' => DataRequestStatus::values(),
            'types' => DataRequestType::members(),
            'erase_days' => Retention::days('closed_accounts'),
            'urls' => ['store' => route('backoffice.data_requests.store', absolute: false), 'members' => route('backoffice.members.index', absolute: false)],
        ]);
    }

    public function show(string $id): Response
    {
        $found = $this->memberRequest($id);

        return Inertia::render('privacy/Show', [
            'request' => [
                ...$this->row($found),
                'staff' => $this->summary->name($found->staff_id),
                'note' => $found->note,
                'completed_at' => $found->completed_at === null ? null : $this->summary->time($found->completed_at->toIso8601ZuluString()),
                'ready' => $found->ready(),
                'bytes' => $found->file_bytes,
                'expires_at' => $found->file_expires_at === null ? null : $this->summary->time($found->file_expires_at->toIso8601ZuluString()),
                'downloaded_at' => $found->downloaded_at === null ? null : $this->summary->time($found->downloaded_at->toIso8601ZuluString()),
                'summary' => $found->summary,
            ],
            'urls' => [
                'list' => route('backoffice.data_requests.index', absolute: false),
                'download' => route('backoffice.data_requests.download', $found->public_id, false),
            ],
        ]);
    }

    /**
     * A request that came outside the website (email, letter, phone): for a copy, or to close the
     * account. The reason says how it came and how the person was identified.
     */
    public function store(Request $request, MemberDirectory $directory): RedirectResponse
    {
        $staff = CurrentStaff::of($request) ?? abort(403);
        $type = DataRequestType::tryFrom((string) $request->input('type')) ?? throw ValidationException::withMessages(['type' => __('backoffice::privacy.errors.type')]);
        $member = $directory->profile(trim((string) $request->input('member', ''))) ?? throw ValidationException::withMessages(['member' => __('backoffice::privacy.errors.member')]);
        $reason = self::reason($request);
        $locale = Locale::tryFrom((string) $member['locale']) ?? Locale::English;

        try {
            $created = $type === DataRequestType::Export
                ? $this->requests->export((int) $member['id'], $locale, Actor::staff($staff->id), $reason)
                : $this->requests->close((int) $member['id'], $locale, Actor::staff($staff->id), $reason);
        } catch (ApiException $e) {
            return redirect()->route('backoffice.data_requests.index')->with('status', ['tone' => 'error', 'message' => (string) __($e->getMessage(), $e->params)]);
        }

        return redirect()->route('backoffice.data_requests.show', $created->public_id)
            ->with('status', ['tone' => 'success', 'message' => __("backoffice::privacy.done.{$type->value}")]);
    }

    /** Downloading a member's copy is sensitive (12 §1.4): a reason, audited, then a link for a few minutes. */
    public function download(Request $request, string $id, AuditLog $audit): HttpResponse
    {
        $staff = CurrentStaff::of($request) ?? abort(403);
        $found = $this->memberRequest($id);
        if (! $found->ready()) {
            return redirect()->route('backoffice.data_requests.show', $id)->with('status', ['tone' => 'error', 'message' => __('privacy.export_expired')]);
        }
        $audit->record('privacy.export.downloaded', 'user', $found->user_id, after: ['request' => $found->public_id], reason: self::reason($request), actor: Actor::staff($staff->id));

        return Inertia::location(URL::temporarySignedRoute('backoffice.data_requests.file', now()->addMinutes(5), ['id' => $id], absolute: false));
    }

    /** The file itself, behind a link that lasts a few minutes (`download`). */
    public function file(string $id): StreamedResponse
    {
        $found = $this->memberRequest($id);
        try {
            return $this->requests->download($found);
        } catch (ApiException) {
            abort(410);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function row(DataRequest $row): array
    {
        $member = $this->members->find($row->user_id);

        return [
            'id' => $row->public_id,
            'type' => $row->type->value,
            'status' => $row->status->value,
            'overdue' => $row->overdue(),
            // A closed account a legal hold keeps: it is erased when the hold ends (K-4-20).
            'held' => $row->type === DataRequestType::Deletion && $row->status === DataRequestStatus::Open && in_array($row->user_id, $this->held(), true),
            'source' => $row->source,
            'member' => $member?->publicId,
            'member_name' => $member?->displayName,
            'member_url' => $member === null ? null : route('backoffice.members.show', $member->publicId, false),
            'created_at' => $this->summary->time($row->created_at?->toIso8601ZuluString()),
            'due_at' => $this->summary->time($row->due_at->toIso8601ZuluString()),
            'url' => route('backoffice.data_requests.show', $row->public_id, false),
        ];
    }

    /** A member's request; a copy for an authority is on its legal request only (K-4-20). */
    private function memberRequest(string $id): DataRequest
    {
        $found = $this->requests->find($id);
        if ($found === null || ! in_array($found->type->value, DataRequestType::members(), true)) {
            abort(404);
        }

        return $found;
    }

    /** @return list<int> */
    private function held(): array
    {
        return $this->heldMembers ??= $this->holds->members();
    }

    /** @throws ValidationException reason: a sentence, at least 10 letters */
    private static function reason(Request $request): string
    {
        $reason = Text::normalize((string) $request->input('reason', ''));
        if (Text::length($reason) < 10) {
            throw ValidationException::withMessages(['reason' => __('backoffice::privacy.errors.reason')]);
        }

        return $reason;
    }
}
