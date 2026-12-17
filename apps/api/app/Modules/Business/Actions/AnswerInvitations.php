<?php

declare(strict_types=1);

namespace App\Modules\Business\Actions;

use App\Modules\Business\Contracts\TeamChange;
use App\Modules\Business\Events\TeamChanged;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessInvitation;
use App\Modules\Business\Models\BusinessMember;
use App\Modules\Identity\Contracts\Affiliations;
use App\Modules\Identity\Contracts\Members;
use App\Shared\Audit\Actor;
use App\Shared\Audit\AuditLog;
use App\Shared\Http\ApiException;
use App\Shared\Messaging\Destination;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * The invitations waiting for a member (K-5-02): those sent to one of their verified numbers, not
 * expired. Accepting needs that number to be theirs, verified, when they accept; a member belongs
 * to one business at a time, so one who owns or works for a business must leave it first.
 */
final readonly class AnswerInvitations
{
    public function __construct(
        private Members $members,
        private Affiliations $affiliations,
        private AuditLog $audit,
        private ManageTeam $team,
    ) {}

    /**
     * The invitations waiting for the member, the newest first, with their businesses.
     *
     * @return Collection<int, BusinessInvitation>
     */
    public function waitingFor(int $memberId): Collection
    {
        $hashes = $this->hashesOf($memberId);
        if ($hashes === []) {
            return new Collection;
        }

        return BusinessInvitation::open(BusinessInvitation::query())->with('business')->whereIn('phone_hash', array_keys($hashes))
            ->whereHas('business', static fn ($query) => $query->where('verification_status', 'verified')->where('status', 'active'))
            ->orderByDesc('id')->get();
    }

    /** The member owns a business or works for one: they cannot join another now. */
    public function inABusiness(int $memberId): bool
    {
        return BusinessMember::query()->where('user_id', $memberId)->exists();
    }

    /**
     * @throws ApiException not_found (404), invitation_closed (409), already_in_business (409), team_full (409)
     */
    public function accept(int $memberId, string $invitationId): Business
    {
        try {
            return DB::transaction(function () use ($memberId, $invitationId): Business {
                $invitation = $this->mine($memberId, $invitationId);
                $business = Business::query()->whereKey($invitation->business_id)->lockForUpdate()->first();
                if ($business === null || ! ManageTeam::verifiedAndOpen($business)) {
                    throw new ApiException('invitation_closed', 'business::errors.invitation_closed', 409);
                }
                if ($this->inABusiness($memberId)) {
                    throw new ApiException('already_in_business', 'business::errors.already_in_business', 409);
                }
                // This invitation holds a seat; the team may have filled up since others were sent.
                $max = $this->team->maxMembers($business);
                if (BusinessMember::query()->where('business_id', $business->id)->count() >= $max) {
                    throw new ApiException('team_full', 'business::errors.team_full', 409, params: ['max' => $max]);
                }

                BusinessMember::query()->create([
                    'business_id' => $business->id,
                    'user_id' => $memberId,
                    'role' => $invitation->role->value,
                    'invited_by' => $invitation->invited_by,
                    'created_at' => now(),
                ]);
                $invitation->forceFill(['status' => BusinessInvitation::ACCEPTED, 'responded_at' => now(), 'user_id' => $memberId])->save();
                $this->affiliations->join($memberId, $business->id);
                $this->audit->record('business.team.joined', 'business', $business->id, after: [
                    'invitation' => $invitation->public_id, 'member' => $memberId, 'role' => $invitation->role->value,
                ], actor: Actor::user($memberId));
                event(new TeamChanged(TeamChange::Joined, $business->id, $business->name, $business->owner_user_id, $memberId, $invitation->role));

                return $business;
            });
        } catch (UniqueConstraintViolationException) {
            // Two answers at once: the member joined another business a moment ago.
            throw new ApiException('already_in_business', 'business::errors.already_in_business', 409);
        }
    }

    /**
     * @throws ApiException not_found (404), invitation_closed (409)
     */
    public function decline(int $memberId, string $invitationId): void
    {
        DB::transaction(function () use ($memberId, $invitationId): void {
            $invitation = $this->mine($memberId, $invitationId);
            $invitation->forceFill(['status' => BusinessInvitation::DECLINED, 'responded_at' => now(), 'user_id' => $memberId])->save();
            $this->audit->record('business.team.declined', 'business', $invitation->business_id, after: [
                'invitation' => $invitation->public_id, 'member' => $memberId,
            ], actor: Actor::user($memberId));
        });
    }

    /**
     * An invitation to one of the member's verified numbers, still open.
     *
     * @throws ApiException not_found (404), invitation_closed (409)
     */
    private function mine(int $memberId, string $invitationId): BusinessInvitation
    {
        $invitation = BusinessInvitation::query()->where('public_id', $invitationId)->lockForUpdate()->first();
        if ($invitation === null || ! array_key_exists($invitation->phone_hash, $this->hashesOf($memberId))) {
            throw new ApiException('not_found', 'errors.not_found', 404);
        }
        if (! $invitation->isOpen()) {
            throw new ApiException('invitation_closed', 'business::errors.invitation_closed', 409);
        }

        return $invitation;
    }

    /**
     * The keyed hashes of the member's verified numbers, with each number.
     *
     * @return array<string, string> hash => E.164
     */
    public function hashesOf(int $memberId): array
    {
        $member = $this->members->find($memberId);
        $hashes = [];
        foreach ($member === null ? [] : $member->verifiedPhones as $e164) {
            $hashes[Destination::hash($e164)] = $e164;
        }

        return $hashes;
    }
}
