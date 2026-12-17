<?php

declare(strict_types=1);

namespace App\Modules\BackOffice\Http\Controllers;

use App\Modules\BackOffice\Http\CurrentStaff;
use App\Modules\BackOffice\Http\DecisionSummary;
use App\Modules\Identity\Contracts\Members;
use App\Modules\Identity\Contracts\StaffPermission;
use App\Modules\Identity\Contracts\VerificationData;
use App\Modules\Identity\Contracts\VerificationRejection;
use App\Modules\Identity\Contracts\Verifications;
use App\Modules\Identity\Contracts\VerificationStatus;
use App\Shared\Http\ApiException;
use App\Shared\Table\TableQuery;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Members' identity checks (K-5-10, ACC-08): the identity papers members sent, the oldest first;
 * for one, the name and the end of the number the member gave beside the photos, and mark the
 * identity as checked, or refuse with a reason the member reads in their language. A mark can be
 * withdrawn with a written reason. Opening the paper is audited; staff never change what the
 * member sent. The same pages as business verification, with their own words.
 */
final class IdentityChecksController
{
    public function __construct(
        private readonly Verifications $verifications,
        private readonly Members $members,
        private readonly DecisionSummary $summary,
    ) {}

    public function index(Request $request): Response
    {
        $query = TableQuery::fromRequest($request, sortable: ['submitted_at', 'reviewed_at'], filterable: ['status'], defaultSort: 'submitted_at', defaultDirection: 'asc');

        return Inertia::render('businesses/Index', [
            'kind' => 'identity',
            'verifications' => $this->verifications->list($query, Verifications::IDENTITY)->map(fn (VerificationData $check): array => [
                'id' => $check->publicId,
                'name' => $check->name,
                'document' => $check->document->label(),
                'photos' => count($check->documents),
                'status' => $check->status->value,
                'submitted_at' => $this->summary->time($check->submittedAt->toIso8601ZuluString()),
                'reviewed_at' => $check->reviewedAt === null ? null : $this->summary->time($check->reviewedAt->toIso8601ZuluString()),
                'url' => route('backoffice.identity_checks.show', $check->publicId, false),
            ])->toArray(),
            'query' => $query->toArray(),
            'statuses' => VerificationStatus::values(),
            'waiting' => trans_choice('backoffice::identity_checks.waiting', $this->verifications->waiting(Verifications::IDENTITY)),
        ]);
    }

    public function show(Request $request, string $id): Response
    {
        $check = $this->check($id);
        $staff = CurrentStaff::of($request) ?? abort(403);
        $this->verifications->viewed($id, $staff->id);
        $member = $this->members->find($check->memberId);
        $latest = $this->verifications->latestFor($check->memberId, Verifications::IDENTITY);

        return Inertia::render('businesses/Show', [
            'kind' => 'identity',
            'verification' => [
                'id' => $check->publicId,
                'name' => $check->name,
                'document' => $check->document->label(),
                'number_end' => $check->numberEnd,
                'status' => $check->status->value,
                'reason' => $check->reason?->label(),
                'note' => $check->note,
                'submitted_at' => $this->summary->time($check->submittedAt->toIso8601ZuluString()),
                'reviewed_by' => $this->summary->name($check->reviewedBy),
                'reviewed_at' => $check->reviewedAt === null ? null : $this->summary->time($check->reviewedAt->toIso8601ZuluString()),
                'documents_deleted' => $check->documentsDeletedAt !== null,
                'documents' => array_map(static fn (string $state, int $index): array => [
                    'state' => $state,
                    'url' => $state === 'ready' && $check->documentsDeletedAt === null ? route('backoffice.identity_checks.document', [$check->publicId, $index], false) : null,
                ], $check->documents, array_keys($check->documents)),
                'superseded' => $latest !== null && $latest->id !== $check->id,
            ],
            'business' => null,
            'member' => $member === null ? null : [
                'id' => $member->publicId,
                'name' => $member->displayName,
                'member_since' => $member->memberSince === null ? null : $this->summary->time($member->memberSince->toIso8601ZuluString()),
                'phone_verified' => $member->hasVerifiedPhone(),
                'url' => $staff->can(StaffPermission::UsersView) ? route('backoffice.members.show', $member->publicId, false) : null,
            ],
            'plan' => null,
            'team' => null,
            'reasons' => array_map(static fn (VerificationRejection $reason): array => [
                'code' => $reason->value,
                'label' => $reason->label(),
                'help' => $reason->help(type: Verifications::IDENTITY),
            ], VerificationRejection::cases()),
            'urls' => [
                'list' => route('backoffice.identity_checks.index', absolute: false),
                'approve' => route('backoffice.identity_checks.approve', $check->publicId, false),
                'reject' => route('backoffice.identity_checks.reject', $check->publicId, false),
                'revoke' => route('backoffice.identity_checks.revoke', $check->publicId, false),
            ],
        ]);
    }

    /** A cleaned photo of the paper: private, never cached, for staff with the permission. */
    public function document(string $id, int $index): HttpResponse
    {
        $this->check($id);
        $bytes = $this->verifications->document($id, $index) ?? abort(404);

        return response($bytes, 200, [
            'Content-Type' => 'image/webp',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Disposition' => 'inline',
        ]);
    }

    public function approve(Request $request, string $id): RedirectResponse
    {
        return $this->decide($request, $id, 'approved', fn (int $staffId) => $this->verifications->approve($id, $staffId, null));
    }

    public function reject(Request $request, string $id): RedirectResponse
    {
        $data = $request->validate([
            'reason_code' => ['required', Rule::enum(VerificationRejection::class)],
            'note' => ['nullable', 'string', 'max:2000'],
        ]);

        return $this->decide($request, $id, 'rejected', fn (int $staffId) => $this->verifications->reject($id, $staffId, VerificationRejection::from((string) $data['reason_code']), $data['note'] ?? null));
    }

    public function revoke(Request $request, string $id): RedirectResponse
    {
        $reason = (string) $request->input('reason', '');

        return $this->decide($request, $id, 'revoked', fn (int $staffId) => $this->verifications->revoke($id, $staffId, $reason));
    }

    /** An identity check by its id; a business's verification is not opened here. */
    private function check(string $id): VerificationData
    {
        $check = $this->verifications->find($id);

        return $check !== null && $check->type === Verifications::IDENTITY ? $check : abort(404);
    }

    /**
     * @param  Closure(int): VerificationData  $decision
     */
    private function decide(Request $request, string $id, string $outcome, Closure $decision): RedirectResponse
    {
        $this->check($id);
        $staff = CurrentStaff::of($request) ?? abort(403);
        try {
            $decision($staff->id);
        } catch (ApiException $e) {
            if (! in_array($e->errorCode, ['verification_decided', 'verification_not_approved'], true)) {
                throw $e;
            }

            return redirect()->route('backoffice.identity_checks.show', $id)->with('status', ['tone' => 'error', 'message' => (string) __($e->getMessage(), $e->params)]);
        }

        return redirect()->route('backoffice.identity_checks.index')
            ->with('status', ['tone' => 'success', 'message' => __("backoffice::identity_checks.done.{$outcome}")]);
    }
}
