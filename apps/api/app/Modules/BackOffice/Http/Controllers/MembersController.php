<?php

declare(strict_types=1);

namespace App\Modules\BackOffice\Http\Controllers;

use App\Modules\BackOffice\Http\CurrentStaff;
use App\Modules\BackOffice\Http\DecisionSummary;
use App\Modules\BackOffice\Http\SellerRiskView;
use App\Modules\Billing\Contracts\CreditData;
use App\Modules\Billing\Contracts\Credits;
use App\Modules\Billing\Contracts\PriceBook;
use App\Modules\Billing\Contracts\ProductData;
use App\Modules\Billing\Contracts\ProductKind;
use App\Modules\Catalogue\Contracts\RuleCodeData;
use App\Modules\Catalogue\Contracts\RuleCodes;
use App\Modules\Identity\Contracts\MemberDirectory;
use App\Modules\Identity\Contracts\MemberKind;
use App\Modules\Identity\Contracts\MemberStanding;
use App\Modules\Identity\Contracts\MemberStatus;
use App\Modules\Identity\Contracts\StaffPermission;
use App\Modules\Listings\Contracts\ListingStates;
use App\Modules\Trust\Contracts\SanctionData;
use App\Modules\Trust\Contracts\Sanctions;
use App\Modules\Trust\Contracts\SanctionType;
use App\Shared\Audit\Actor;
use App\Shared\Audit\AuditLog;
use App\Shared\Http\ApiException;
use App\Shared\I18n\Locale;
use App\Shared\Table\TableQuery;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Members (K-2-21, ADM-03; 09 §6): find one by phone, email, name or id; see their numbers,
 * devices, ads, risk score (K-7-10), strikes and sanctions; warn, suspend or ban them under a published rule with a
 * reason; lift a sanction with a reason; sign them out of every device. Opening a member is
 * audited (12: the weekly review looks for profiles opened without a decision). Nothing here
 * changes what a member wrote.
 */
final class MembersController
{
    public function __construct(
        private readonly MemberDirectory $directory,
        private readonly MemberStanding $standing,
        private readonly Sanctions $sanctions,
        private readonly ListingStates $listings,
        private readonly RuleCodes $rules,
        private readonly DecisionSummary $summary,
        private readonly AuditLog $audit,
        private readonly Credits $credits,
        private readonly PriceBook $prices,
        private readonly SellerRiskView $risk,
    ) {}

    public function index(Request $request): Response
    {
        $query = TableQuery::fromRequest($request, sortable: ['created_at', 'last_seen_at'], filterable: ['status', 'kind'], defaultSort: 'created_at', defaultDirection: 'desc');

        return Inertia::render('members/Index', [
            'members' => $this->directory->search($query)->map(fn (array $row): array => [
                ...$row,
                'created_at' => $this->summary->time($row['created_at']),
                'last_seen_at' => $row['last_seen_at'] === null ? null : $this->summary->time($row['last_seen_at']),
                'url' => route('backoffice.members.show', $row['public_id'], false),
            ])->toArray(),
            'query' => $query->toArray(),
            'statuses' => array_map(static fn (MemberStatus $s): string => $s->value, MemberStatus::cases()),
            'kinds' => array_map(static fn (MemberKind $k): string => $k->value, MemberKind::cases()),
        ]);
    }

    public function show(Request $request, string $id): Response
    {
        $member = $this->directory->profile($id) ?? abort(404);
        $staff = CurrentStaff::of($request) ?? abort(403);
        $locale = Locale::current();
        $this->audit->record('identity.member.viewed', 'user', $member['id'], actor: Actor::staff($staff->id));

        $strikes = $this->sanctions->strikes($member['id']);
        $title = fn (?string $code): ?string => $code === null ? null : $this->rules->find($code)?->title($locale);

        return Inertia::render('members/Show', [
            'member' => [
                ...$member,
                'created_at' => $this->summary->time($member['created_at']),
                'last_seen_at' => $member['last_seen_at'] === null ? null : $this->summary->time($member['last_seen_at']),
                'posting_blocked_until' => $member['posting_blocked_until'] === null ? null : $this->summary->time($member['posting_blocked_until']),
            ],
            'ads' => $this->listings->countsOf($member['id']),
            // K-7-10: points from plain rules, with every line that counted. It informs; nothing acts on it.
            'risk' => $this->risk->of($member['id']),
            'strikes' => [
                'count' => $strikes->count(),
                'ban_review' => $strikes->banReview,
                'items' => array_map(fn (array $item): array => [
                    'rule_code' => $item['rule_code'],
                    'rule_title' => $title($item['rule_code']),
                    'at' => $this->summary->time($item['at']->toIso8601ZuluString()),
                    'until' => $this->summary->time($item['until']->toIso8601ZuluString()),
                ], $strikes->items),
            ],
            'sanctions' => array_map(fn (SanctionData $s): array => [
                'id' => $s->id,
                'type' => $s->type->value,
                // A block from 5 strikes that also holds the member's ads off the site.
                'pauses_ads' => $s->pausesAds,
                'rule_code' => $s->ruleCode,
                'rule_title' => $title($s->ruleCode),
                'reason' => $s->reason,
                // Null: imposed automatically (strikes, a severe removal).
                'by' => $this->summary->name($s->staffId),
                'starts_at' => $this->summary->time($s->startsAt->toIso8601ZuluString()),
                'ends_at' => $s->endsAt === null ? null : $this->summary->time($s->endsAt->toIso8601ZuluString()),
                'lifted_at' => $s->liftedAt === null ? null : $this->summary->time($s->liftedAt->toIso8601ZuluString()),
                'lifted_by' => $this->summary->name($s->liftedBy),
                'lift_reason' => $s->liftReason,
                'active' => $s->active(),
                'can_lift' => $s->active() && $staff->can($s->type === SanctionType::Ban ? StaffPermission::UsersBan : StaffPermission::UsersSanction),
                'lift_url' => route('backoffice.members.lift', ['id' => $id, 'sanction' => $s->id], false),
            ], $this->sanctions->of($member['id'])),
            // A sanction names a rule for what cannot be published, or for the account (BR7).
            'rules' => array_values(array_map(static fn (RuleCodeData $rule): array => [
                'code' => $rule->code,
                'group' => $rule->groupName($locale),
                'title' => $rule->title($locale),
                'explanation' => $rule->explanation($locale),
                'fix_hint' => null,
                'severity' => $rule->severity->value,
            ], array_filter($this->rules->all(), static fn (RuleCodeData $rule): bool => $rule->removes()))),
            // Free boosts (K-6-10): seen by those who see orders, given by those who give boosts.
            'credits' => $staff->can(StaffPermission::BillingOrders) || $staff->can(StaffPermission::BillingGrant) ? [
                'items' => array_map(fn (CreditData $credit): array => [
                    'id' => $credit->publicId,
                    'product' => $credit->productName,
                    'units' => $credit->units,
                    'left' => $credit->left,
                    'source' => $credit->source,
                    'expires_at' => $this->summary->time($credit->expiresAt->toIso8601ZuluString()),
                    'by' => $this->summary->name($credit->grantedBy),
                    'reason' => $credit->reason,
                ], $this->credits->grants($member['id'])),
                'boosts' => $staff->can(StaffPermission::BillingGrant) ? array_values(array_map(
                    static fn (ProductData $p): array => ['code' => $p->code, 'name' => $p->name],
                    array_filter($this->prices->products(ProductKind::Boost), static fn (ProductData $p): bool => $p->active),
                )) : [],
                'give_url' => $staff->can(StaffPermission::BillingGrant) ? route('backoffice.members.credits', $id, false) : null,
                'max_units' => (int) config('billing.credits.max_units', 10),
                'max_days' => (int) config('billing.credits.max_days', 365),
            ] : null,
            'can' => [
                'warn' => $staff->can(StaffPermission::UsersSanction),
                'suspend' => $staff->can(StaffPermission::UsersSanction),
                'ban' => $staff->can(StaffPermission::UsersBan),
                'end_sessions' => $staff->can(StaffPermission::UsersSessionsReset),
            ],
            'urls' => [
                'warn' => route('backoffice.members.warn', $id, false),
                'suspend' => route('backoffice.members.suspend', $id, false),
                'ban' => route('backoffice.members.ban', $id, false),
                'end_sessions' => route('backoffice.members.sessions.end', $id, false),
                'release_phone' => route('backoffice.members.phones.release', $id, false),
                'list' => route('backoffice.members.index', absolute: false),
            ],
        ]);
    }

    /** Gives the member free boosts (K-6-10), with a reason; audited by Billing. */
    public function giveCredits(Request $request, string $id): RedirectResponse
    {
        $member = $this->directory->profile($id) ?? abort(404);
        $staff = CurrentStaff::of($request) ?? abort(403);
        $data = $request->validate([
            'product' => ['required', 'string', 'max:40'],
            'units' => ['required', 'integer', 'min:1'],
            'days' => ['required', 'integer', 'min:1'],
            'reason' => ['required', 'string', 'max:2000'],
        ]);
        $credit = $this->credits->give($member['id'], (string) $data['product'], (int) $data['units'], (int) $data['days'], $staff->id, (string) $data['reason']);

        return redirect()->route('backoffice.members.show', $id)->with('status', ['tone' => 'success', 'message' => __('backoffice::members.credits.given', [
            'units' => $credit->units,
            'product' => $credit->productName,
            'date' => $this->summary->time($credit->expiresAt->toIso8601ZuluString()),
        ])]);
    }

    public function warn(Request $request, string $id): RedirectResponse
    {
        return $this->act($request, $id, 'warned', fn (int $memberId, int $staffId) => $this->sanctions->warn($memberId, $staffId, self::rule($request), self::reason($request)));
    }

    public function suspend(Request $request, string $id): RedirectResponse
    {
        $days = $request->input('days');
        $days = $days === null || $days === '' || $days === 'lifted' ? null : (int) $days;

        return $this->act($request, $id, 'suspended', fn (int $memberId, int $staffId) => $this->sanctions->suspend($memberId, $staffId, self::rule($request), self::reason($request), $days));
    }

    public function ban(Request $request, string $id): RedirectResponse
    {
        return $this->act($request, $id, 'banned', fn (int $memberId, int $staffId) => $this->sanctions->ban($memberId, $staffId, self::rule($request), self::reason($request)));
    }

    /** Lifting a ban needs users.ban; other sanctions, users.sanction (the route's own check). */
    public function lift(Request $request, string $id, int $sanction): RedirectResponse
    {
        $found = $this->sanctions->find($sanction) ?? abort(404);
        $staff = CurrentStaff::of($request) ?? abort(403);
        if ($found->type === SanctionType::Ban && ! $staff->can(StaffPermission::UsersBan)) {
            abort(403);
        }

        return $this->act($request, $id, 'lifted', function (int $memberId, int $staffId) use ($found, $request): void {
            if (! in_array($found->id, array_map(static fn (SanctionData $s): int => $s->id, $this->sanctions->of($memberId)), true)) {
                abort(404);
            }
            $this->sanctions->lift($found->id, $staffId, self::reason($request));
        });
    }

    public function endSessions(Request $request, string $id): RedirectResponse
    {
        return $this->act($request, $id, 'sessions_ended', fn (int $memberId, int $staffId) => $this->standing->endSessions($memberId, $staffId, self::reason($request)));
    }

    /**
     * Takes a number off the account for someone who now holds it (users.sessions_reset, with a
     * reason). It leaves the member's ads; they are told.
     */
    public function releasePhone(Request $request, string $id): RedirectResponse
    {
        try {
            return $this->act($request, $id, 'phone_released', fn (int $memberId, int $staffId) => $this->standing->releasePhone($memberId, trim((string) $request->input('phone', '')), $staffId, self::reason($request)));
        } catch (ApiException $e) {
            if ($e->errorCode !== 'phone_not_found') {
                throw $e;
            }

            return redirect()->route('backoffice.members.show', $id)->withErrors(['phone' => __('backoffice::members.phones.not_on_account')]);
        }
    }

    /**
     * @param  Closure(int, int): mixed  $action  member id, staff id
     */
    private function act(Request $request, string $id, string $done, Closure $action): RedirectResponse
    {
        $member = $this->directory->profile($id) ?? abort(404);
        $staff = CurrentStaff::of($request) ?? abort(403);

        try {
            $action($member['id'], $staff->id);
        } catch (ApiException $e) {
            if ($e->errorCode !== 'sanction_not_active') {
                throw $e;
            }

            return redirect()->route('backoffice.members.show', $id)->with('status', ['tone' => 'error', 'message' => (string) __($e->getMessage(), $e->params)]);
        }

        return redirect()->route('backoffice.members.show', $id)
            ->with('status', ['tone' => 'success', 'message' => __("backoffice::members.done.{$done}")]);
    }

    private static function rule(Request $request): string
    {
        return strtoupper(trim((string) $request->input('rule_code', '')));
    }

    private static function reason(Request $request): string
    {
        return trim((string) $request->input('reason', ''));
    }
}
