<?php

declare(strict_types=1);

namespace App\Modules\BackOffice\Http\Controllers;

use App\Modules\BackOffice\Http\CurrentStaff;
use App\Modules\BackOffice\Http\DecisionSummary;
use App\Modules\BackOffice\Http\LocalTimes;
use App\Modules\Billing\Contracts\BusinessPlans;
use App\Modules\Billing\Contracts\OrderData;
use App\Modules\Billing\Contracts\Orders;
use App\Modules\Billing\Contracts\PriceBook;
use App\Modules\Billing\Contracts\ProductData;
use App\Modules\Billing\Contracts\ProductKind;
use App\Modules\Business\Contracts\Businesses;
use App\Modules\Catalogue\Contracts\Places;
use App\Modules\Identity\Contracts\Members;
use App\Modules\Identity\Contracts\StaffPermission;
use App\Modules\Identity\Contracts\VerificationData;
use App\Modules\Identity\Contracts\VerificationRejection;
use App\Modules\Identity\Contracts\Verifications;
use App\Modules\Identity\Contracts\VerificationStatus;
use App\Shared\Http\ApiException;
use App\Shared\I18n\Locale;
use App\Shared\Money\Money;
use App\Shared\Money\MoneyFormatter;
use App\Shared\Table\TableQuery;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Business verification (K-5-01, BIZ-01): the papers members sent, the oldest first; for one, the
 * business's details beside the photos, and approve, or refuse with a reason the member reads in
 * their language. A verified business's badge can be withdrawn with a written reason. Opening the
 * papers is audited, as opening a member's account is; staff never change what the member sent.
 * A verified business's plan shows here, and staff with `billing.grant` can give one (K-6-09);
 * so does its team, read only (K-5-02).
 */
final class BusinessesController
{
    public function __construct(
        private readonly Verifications $verifications,
        private readonly Businesses $businesses,
        private readonly Members $members,
        private readonly Places $places,
        private readonly DecisionSummary $summary,
        private readonly BusinessPlans $plans,
        private readonly Orders $orders,
        private readonly PriceBook $prices,
        private readonly LocalTimes $times,
    ) {}

    public function index(Request $request): Response
    {
        $query = TableQuery::fromRequest($request, sortable: ['submitted_at', 'reviewed_at'], filterable: ['status'], defaultSort: 'submitted_at', defaultDirection: 'asc');

        return Inertia::render('businesses/Index', [
            'kind' => 'business',
            'verifications' => $this->verifications->list($query)->map(fn (VerificationData $verification): array => [
                'id' => $verification->publicId,
                'name' => $verification->name,
                'document' => $verification->document->label(),
                'photos' => count($verification->documents),
                'status' => $verification->status->value,
                'submitted_at' => $this->summary->time($verification->submittedAt->toIso8601ZuluString()),
                'reviewed_at' => $verification->reviewedAt === null ? null : $this->summary->time($verification->reviewedAt->toIso8601ZuluString()),
                'url' => route('backoffice.businesses.show', $verification->publicId, false),
            ])->toArray(),
            'query' => $query->toArray(),
            'statuses' => VerificationStatus::values(),
            'waiting' => trans_choice('backoffice::businesses.waiting', $this->verifications->waiting()),
        ]);
    }

    public function show(Request $request, string $id): Response
    {
        $verification = $this->business($id);
        $staff = CurrentStaff::of($request) ?? abort(403);
        $this->verifications->viewed($id, $staff->id);
        $locale = Locale::current();
        $business = $verification->businessId === null ? null : $this->businesses->find($verification->businessId);
        $member = $this->members->find($verification->memberId);
        $city = $business?->cityId === null ? null : $this->places->find($business->cityId);
        $latest = $this->verifications->latestFor($verification->memberId);

        return Inertia::render('businesses/Show', [
            'kind' => 'business',
            'verification' => [
                'id' => $verification->publicId,
                'name' => $verification->name,
                'document' => $verification->document->label(),
                'number_end' => $verification->numberEnd,
                'status' => $verification->status->value,
                'reason' => $verification->reason?->label(),
                'note' => $verification->note,
                'submitted_at' => $this->summary->time($verification->submittedAt->toIso8601ZuluString()),
                'reviewed_by' => $this->summary->name($verification->reviewedBy),
                'reviewed_at' => $verification->reviewedAt === null ? null : $this->summary->time($verification->reviewedAt->toIso8601ZuluString()),
                'documents_deleted' => $verification->documentsDeletedAt !== null,
                // Each photo: being cleaned, ready (with its address), or unreadable.
                'documents' => array_map(static fn (string $state, int $index): array => [
                    'state' => $state,
                    'url' => $state === 'ready' && $verification->documentsDeletedAt === null ? route('backoffice.businesses.document', [$verification->publicId, $index], false) : null,
                ], $verification->documents, array_keys($verification->documents)),
                // A newer verification of the same member exists: this one is history.
                'superseded' => $latest !== null && $latest->id !== $verification->id,
            ],
            'business' => $business === null ? null : [
                'name' => $business->name,
                'type' => $business->type->label($locale),
                'registration_no' => $business->registrationNo,
                'city' => $city?->name($locale),
                'status' => $business->status,
            ],
            'member' => $member === null ? null : [
                'id' => $member->publicId,
                'name' => $member->displayName,
                'member_since' => $member->memberSince === null ? null : $this->summary->time($member->memberSince->toIso8601ZuluString()),
                'phone_verified' => $member->hasVerifiedPhone(),
                'url' => $staff->can(StaffPermission::UsersView) ? route('backoffice.members.show', $member->publicId, false) : null,
            ],
            'plan' => $business === null || $business->verification !== 'verified' ? null : $this->plan($business->id, $verification->publicId, $staff->can(StaffPermission::BillingGrant), $locale),
            // Who works for the business (K-5-02), read only: staff never change a business's team [A].
            'team' => $business === null ? null : $this->team($business->id, $staff->can(StaffPermission::UsersView), $locale),
            'reasons' => array_map(static fn (VerificationRejection $reason): array => [
                'code' => $reason->value,
                'label' => $reason->label(),
                'help' => $reason->help(),
            ], VerificationRejection::cases()),
            'urls' => [
                'list' => route('backoffice.businesses.index', absolute: false),
                'approve' => route('backoffice.businesses.approve', $verification->publicId, false),
                'reject' => route('backoffice.businesses.reject', $verification->publicId, false),
                'revoke' => route('backoffice.businesses.revoke', $verification->publicId, false),
            ],
        ]);
    }

    /** A cleaned photo of the papers: private, never cached, for staff with the permission. */
    public function document(string $id, int $index): HttpResponse
    {
        $this->business($id);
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
        $note = (string) $request->input('note', '');

        return $this->decide($request, $id, 'approved', fn (int $staffId) => $this->verifications->approve($id, $staffId, $note));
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

    /**
     * Gives the verified business a plan free (K-6-09): it starts when its plans run out, or now.
     * Audited with the reason, as `billing.order.granted`.
     */
    public function grantPlan(Request $request, string $id): RedirectResponse
    {
        $data = $request->validate([
            'product' => ['required', 'string', 'max:40'],
            'reason' => ['required', 'string', 'max:2000'],
        ]);
        $verification = $this->business($id);
        $staff = CurrentStaff::of($request) ?? abort(403);
        $business = $verification->businessId === null ? null : $this->businesses->find($verification->businessId);
        if ($business === null || $business->verification !== 'verified') {
            return redirect()->route('backoffice.businesses.show', $id)->with('status', ['tone' => 'error', 'message' => __('backoffice::businesses.plan.not_verified')]);
        }

        $order = $this->orders->grantPlan($business->id, (string) $data['product'], $staff->id, (string) $data['reason']);
        $item = $order->items[0] ?? null;

        return redirect()->route('backoffice.businesses.show', $id)->with('status', ['tone' => 'success', 'message' => __('backoffice::businesses.plan.granted', [
            'product' => $item->productName ?? '',
            'from' => $item?->startsAt === null ? '' : $this->times->dateTime($item->startsAt),
            'to' => $item?->endsAt === null ? '' : $this->times->dateTime($item->endsAt),
        ])]);
    }

    /**
     * The business's team (K-5-02): its members with their role and since when, without their
     * numbers, and how many invitations wait.
     *
     * @return array{members: list<array{name: string|null, role: string, role_label: string, joined_at: string|null, url: string|null}>, invitations: string}
     */
    private function team(int $businessId, bool $canOpenMembers, Locale $locale): array
    {
        $members = [];
        foreach ($this->businesses->team($businessId) as $teamMember) {
            $member = $this->members->find($teamMember->memberId);
            $members[] = [
                'name' => $member?->displayName,
                'role' => $teamMember->role->value,
                'role_label' => $teamMember->role->label($locale),
                'joined_at' => $teamMember->joinedAt === null ? null : $this->times->dateTime($teamMember->joinedAt),
                'url' => $canOpenMembers && $member !== null ? route('backoffice.members.show', $member->publicId, false) : null,
            ];
        }

        return ['members' => $members, 'invitations' => trans_choice('backoffice::businesses.team.invitations', $this->businesses->invitationsWaiting($businessId))];
    }

    /**
     * The business's plan now, its plan orders, and the plans staff may give.
     *
     * @return array<string, mixed>
     */
    private function plan(int $businessId, string $verificationId, bool $canGrant, Locale $locale): array
    {
        $plan = $this->plans->current($businessId);

        return [
            'name' => $plan->name,
            'until' => $plan->until === null ? null : $this->times->dateTime($plan->until),
            'booked_until' => $plan->runEnd === null || $plan->until === null || $plan->runEnd->equalTo($plan->until) ? null : $this->times->dateTime($plan->runEnd),
            'offer' => $plan->offer?->value,
            'orders' => array_map(fn (OrderData $order): array => [
                'id' => $order->publicId,
                'product' => $order->items[0]->productName ?? '',
                'status' => $order->status->value,
                'offer' => $order->offer?->value,
                'from' => ($order->items[0]->startsAt ?? null) === null ? null : $this->times->dateTime($order->items[0]->startsAt),
                'to' => ($order->items[0]->endsAt ?? null) === null ? null : $this->times->dateTime($order->items[0]->endsAt),
                'total' => MoneyFormatter::format(Money::ofMinor($order->totalMinor, $order->currency), $locale),
                'reason' => $order->grantReason,
            ], $this->plans->orders($businessId)),
            'products' => $canGrant ? array_map(static fn (ProductData $p): array => ['code' => $p->code, 'name' => $p->name], array_values(array_filter(
                $this->prices->products(ProductKind::Plan),
                static fn (ProductData $p): bool => $p->active,
            ))) : [],
            'grant_url' => $canGrant ? route('backoffice.businesses.plan', $verificationId, false) : null,
        ];
    }

    /** A business's verification by its id; a member's identity check (K-5-10) is not opened here. */
    private function business(string $id): VerificationData
    {
        $verification = $this->verifications->find($id);

        return $verification !== null && $verification->type === Verifications::BUSINESS ? $verification : abort(404);
    }

    /**
     * @param  Closure(int): VerificationData  $decision
     */
    private function decide(Request $request, string $id, string $outcome, Closure $decision): RedirectResponse
    {
        $verification = $this->business($id);
        $staff = CurrentStaff::of($request) ?? abort(403);

        try {
            $decision($staff->id);
        } catch (ApiException $e) {
            if (! in_array($e->errorCode, ['verification_decided', 'verification_not_approved'], true)) {
                throw $e;
            }

            return redirect()->route('backoffice.businesses.show', $id)->with('status', ['tone' => 'error', 'message' => (string) __($e->getMessage(), $e->params)]);
        }

        return redirect()->route('backoffice.businesses.index')
            ->with('status', ['tone' => 'success', 'message' => __("backoffice::businesses.done.{$outcome}", ['name' => $verification->name])]);
    }
}
