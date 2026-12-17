<?php

declare(strict_types=1);

namespace App\Modules\Business\Actions;

use App\Modules\Business\Contracts\TeamChange;
use App\Modules\Business\Contracts\TeamRole;
use App\Modules\Business\Events\TeamChanged;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessInvitation;
use App\Modules\Business\Models\BusinessMember;
use App\Modules\Identity\Contracts\Affiliations;
use App\Modules\Identity\Contracts\Members;
use App\Modules\Identity\Contracts\PhoneNumber;
use App\Shared\Audit\Actor;
use App\Shared\Audit\AuditLog;
use App\Shared\Http\ApiException;
use App\Shared\Limits\PlanAllowance;
use App\Shared\Messaging\Destination;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A business's team (K-5-02, BIZ-03; 08 §10): its owner invites people by their phone number,
 * cancels an invitation, gives a member another role or removes them; a member leaves.
 *
 * - Only the owner manages the team, and only invites while the business is verified and open.
 *   The owner is never removed nor given another role: a business has one owner, the member who
 *   applied.
 * - An invitation is answered the same way whether or not the number has an account (never say
 *   which). A member who holds the number, verified, is told; nothing is sent to a number without
 *   an account [A]: we do not text strangers at someone else's request. The invitation waits for
 *   whoever signs in with that number, until it expires.
 * - Identity learns who works for the business (Affiliations), so their ads show its badge.
 * - A member who leaves or is removed loses the business's leads at once (K-5-04): those given to
 *   them are given to no one, and those on their ads leave its inbox (LeadInbox::forgetMember).
 * - Every change is audited and announced (TeamChanged).
 */
final readonly class ManageTeam
{
    public function __construct(
        private Members $members,
        private Affiliations $affiliations,
        private AuditLog $audit,
        private PlanAllowance $plans,
    ) {}

    /**
     * @throws ApiException not_business_owner (403), business_not_verified (409), already_in_team (409), already_invited (409), team_full (409)
     * @throws ValidationException phone: the owner's own number
     */
    public function invite(int $ownerId, PhoneNumber $phone, TeamRole $role): BusinessInvitation
    {
        if (! in_array($role, TeamRole::invitable(), true)) {
            throw ValidationException::withMessages(['role' => __('business::errors.team_role')]);
        }

        return DB::transaction(function () use ($ownerId, $phone, $role): BusinessInvitation {
            $business = self::ownedLocked($ownerId);
            if (! self::verifiedAndOpen($business)) {
                throw new ApiException('business_not_verified', 'business::errors.business_not_verified', 409);
            }
            if ($this->members->find($ownerId)?->phoneId($phone) !== null) {
                throw ValidationException::withMessages(['phone' => __('business::errors.own_number')]);
            }
            // Someone in the team holds it already: the owner knows them, so saying so tells nothing new.
            $holder = $this->members->withVerifiedPhone($phone);
            if ($holder !== null && BusinessMember::query()->where('business_id', $business->id)->where('user_id', $holder->id)->exists()) {
                throw new ApiException('already_in_team', 'business::errors.already_in_team', 409);
            }
            $hash = Destination::hash($phone->e164);
            if (BusinessInvitation::open(BusinessInvitation::query())->where('business_id', $business->id)->where('phone_hash', $hash)->exists()) {
                throw new ApiException('already_invited', 'business::errors.already_invited', 409);
            }
            $max = $this->maxMembers($business);
            if (self::seatsTaken($business->id) >= $max) {
                throw new ApiException('team_full', 'business::errors.team_full', 409, params: ['max' => $max]);
            }

            $invitation = BusinessInvitation::query()->create([
                'business_id' => $business->id,
                'phone_hash' => $hash,
                'phone_masked' => $phone->masked(),
                'role' => $role,
                'invited_by' => $ownerId,
                'status' => BusinessInvitation::PENDING,
                'expires_at' => now()->addDays(max(1, (int) config('members.team.invitation_days'))),
            ]);
            $this->audit->record('business.team.invited', 'business', $business->id, after: [
                'invitation' => $invitation->public_id, 'role' => $role->value,
            ], actor: Actor::user($ownerId));
            if ($holder !== null) {
                event(new TeamChanged(TeamChange::Invited, $business->id, $business->name, $ownerId, $holder->id, $role));
            }

            return $invitation;
        });
    }

    /**
     * @throws ApiException not_business_owner (403), not_found (404), invitation_closed (409)
     */
    public function cancel(int $ownerId, string $invitationId): void
    {
        DB::transaction(function () use ($ownerId, $invitationId): void {
            $business = self::ownedLocked($ownerId);
            $invitation = BusinessInvitation::query()->where('public_id', $invitationId)->where('business_id', $business->id)->lockForUpdate()->first()
                ?? throw new ApiException('not_found', 'errors.not_found', 404);
            if ($invitation->status !== BusinessInvitation::PENDING) {
                throw new ApiException('invitation_closed', 'business::errors.invitation_closed', 409);
            }
            $invitation->forceFill(['status' => BusinessInvitation::CANCELLED, 'responded_at' => now()])->save();
            $this->audit->record('business.team.invitation_cancelled', 'business', $business->id, before: ['status' => 'pending'], after: [
                'invitation' => $invitation->public_id, 'status' => 'cancelled',
            ], actor: Actor::user($ownerId));
        });
    }

    /**
     * @throws ApiException not_business_owner (403), not_found (404), owner_stays (409)
     */
    public function changeRole(int $ownerId, string $memberPublicId, TeamRole $role): void
    {
        if (! in_array($role, TeamRole::invitable(), true)) {
            throw ValidationException::withMessages(['role' => __('business::errors.team_role')]);
        }
        DB::transaction(function () use ($ownerId, $memberPublicId, $role): void {
            $business = self::ownedLocked($ownerId);
            $membership = $this->membershipIn($business, $memberPublicId);
            if ($membership->role === $role->value) {
                return;
            }
            $before = $membership->role;
            $membership->forceFill(['role' => $role->value])->save();
            $this->audit->record('business.team.role_changed', 'business', $business->id, before: ['role' => $before], after: [
                'member' => $membership->user_id, 'role' => $role->value,
            ], actor: Actor::user($ownerId));
            event(new TeamChanged(TeamChange::RoleChanged, $business->id, $business->name, $ownerId, $membership->user_id, $role));
        });
    }

    /**
     * @throws ApiException not_business_owner (403), not_found (404), owner_stays (409)
     */
    public function remove(int $ownerId, string $memberPublicId): void
    {
        DB::transaction(function () use ($ownerId, $memberPublicId): void {
            $business = self::ownedLocked($ownerId);
            $membership = $this->membershipIn($business, $memberPublicId);
            $membership->delete();
            $this->affiliations->leave($membership->user_id);
            LeadInbox::forgetMember($business->id, $membership->user_id);
            $this->audit->record('business.team.removed', 'business', $business->id, before: [
                'member' => $membership->user_id, 'role' => $membership->role,
            ], actor: Actor::user($ownerId));
            event(new TeamChanged(TeamChange::Removed, $business->id, $business->name, $ownerId, $membership->user_id, $membership->teamRole()));
        });
    }

    /**
     * The member leaves the team they work for. The owner cannot: closing the account closes the business.
     *
     * @throws ApiException no_team (404), owner_stays (409)
     */
    public function leave(int $memberId): void
    {
        DB::transaction(function () use ($memberId): void {
            $membership = BusinessMember::query()->where('user_id', $memberId)->lockForUpdate()->first()
                ?? throw new ApiException('no_team', 'business::errors.no_team', 404);
            if ($membership->role === BusinessMember::OWNER) {
                throw new ApiException('owner_stays', 'business::errors.owner_leaves', 409);
            }
            $business = Business::query()->findOrFail($membership->business_id);
            $membership->delete();
            $this->affiliations->leave($memberId);
            LeadInbox::forgetMember($business->id, $memberId);
            $this->audit->record('business.team.left', 'business', $business->id, before: [
                'member' => $memberId, 'role' => $membership->role,
            ], actor: Actor::user($memberId));
            event(new TeamChanged(TeamChange::Left, $business->id, $business->name, $business->owner_user_id, $memberId, $membership->teamRole()));
        });
    }

    /**
     * The business closed (its owner closed their account): its team ends, each member is told,
     * and the invitations waiting are cancelled. Safe to run again.
     */
    public function dissolve(int $businessId): void
    {
        DB::transaction(function () use ($businessId): void {
            $business = Business::query()->whereKey($businessId)->lockForUpdate()->first();
            if ($business === null) {
                return;
            }
            $team = BusinessMember::query()->where('business_id', $businessId)->where('role', '!=', BusinessMember::OWNER)->get();
            foreach ($team as $membership) {
                $membership->delete();
                $this->affiliations->leave($membership->user_id);
                LeadInbox::forgetMember($business->id, $membership->user_id);
                event(new TeamChanged(TeamChange::Removed, $business->id, $business->name, $business->owner_user_id, $membership->user_id, $membership->teamRole()));
            }
            $cancelled = BusinessInvitation::query()->where('business_id', $businessId)->where('status', BusinessInvitation::PENDING)
                ->update(['status' => BusinessInvitation::CANCELLED, 'responded_at' => now(), 'updated_at' => now()]);
            if ($team->isNotEmpty() || $cancelled > 0) {
                $this->audit->record('business.team.closed', 'business', $business->id, after: [
                    'members' => $team->count(), 'invitations' => $cancelled,
                ], actor: Actor::system());
            }
        });
    }

    /** Members and invitations waiting: together they may not pass the team's size. */
    public static function seatsTaken(int $businessId): int
    {
        return BusinessMember::query()->where('business_id', $businessId)->count()
            + BusinessInvitation::open(BusinessInvitation::query())->where('business_id', $businessId)->count();
    }

    /**
     * The most people in the team, the owner included: its plan's number once plan limits are on
     * (13 §4.2), else the configured size [A].
     */
    public function maxMembers(Business $business): int
    {
        return max(1, $this->plans->teamMembers($business->owner_user_id) ?? (int) config('members.team.max_members'));
    }

    /** The owner may invite: the business is verified and open. */
    public static function verifiedAndOpen(Business $business): bool
    {
        return $business->verification_status === 'verified' && $business->status === 'active';
    }

    /** @throws ApiException not_business_owner (403) */
    private static function ownedLocked(int $ownerId): Business
    {
        $business = Business::query()->where('owner_user_id', $ownerId)->where('status', 'active')->lockForUpdate()->first();

        return $business ?? throw new ApiException('not_business_owner', 'business::errors.not_business_owner', 403);
    }

    /** @throws ApiException not_found (404), owner_stays (409) */
    private function membershipIn(Business $business, string $memberPublicId): BusinessMember
    {
        $member = $this->members->findByPublicId($memberPublicId);
        $membership = $member === null ? null : BusinessMember::query()->where('business_id', $business->id)->where('user_id', $member->id)->lockForUpdate()->first();
        if ($membership === null) {
            throw new ApiException('not_found', 'errors.not_found', 404);
        }
        if ($membership->role === BusinessMember::OWNER) {
            throw new ApiException('owner_stays', 'business::errors.owner_stays', 409);
        }

        return $membership;
    }
}
