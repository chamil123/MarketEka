<?php

declare(strict_types=1);

namespace App\Modules\Business\Http\Resources;

use App\Modules\Business\Actions\ManageTeam;
use App\Modules\Business\Contracts\TeamRole;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessInvitation;
use App\Modules\Business\Models\BusinessMember;
use App\Modules\Identity\Contracts\MemberData;
use App\Modules\Identity\Contracts\Members;
use App\Modules\Identity\Contracts\PhoneNumber;
use App\Shared\I18n\Locale;

/**
 * A business's team as one of its members sees it (K-5-02), in one language: who is in it, with
 * their role and a masked number (never someone else's whole number); the owner also sees the
 * invitations waiting, by masked number.
 */
final readonly class TeamView
{
    public function __construct(
        private Members $members,
        private ManageTeam $team,
    ) {}

    /**
     * The member's team; null when they own no business and work for none.
     *
     * @return array<string, mixed>|null
     */
    public function of(int $memberId, Locale $locale): ?array
    {
        $own = BusinessMember::query()->where('user_id', $memberId)->first();
        $business = $own === null ? null : Business::query()->find($own->business_id);
        if ($own === null || $business === null) {
            return null;
        }
        $owner = $own->role === BusinessMember::OWNER;
        $open = ManageTeam::verifiedAndOpen($business);
        $max = $this->team->maxMembers($business);

        $rows = BusinessMember::query()->where('business_id', $business->id)->orderBy('created_at')->orderBy('id')->get();
        // The owner first, then managers, then agents, each in the order they joined.
        $order = [TeamRole::Owner->value => 0, TeamRole::Manager->value => 1, TeamRole::Agent->value => 2];
        $rows = $rows->sortBy(static fn (BusinessMember $row): int => $order[$row->role] ?? 3)->values();
        $members = [];
        foreach ($rows as $row) {
            $member = $this->members->find($row->user_id);
            $members[] = [
                'id' => (string) ($member->publicId ?? ''),
                'name' => $member?->displayName,
                'phone' => $member === null ? null : self::masked($member),
                'role' => $row->role,
                'role_label' => $row->teamRole()->label($locale),
                'joined_at' => $row->created_at?->toIso8601ZuluString(),
                'you' => $row->user_id === $memberId,
            ];
        }

        $invitations = ! $owner ? [] : BusinessInvitation::open(BusinessInvitation::query())->where('business_id', $business->id)->orderByDesc('id')->get()
            ->map(static fn (BusinessInvitation $invitation): array => [
                'id' => $invitation->public_id,
                'phone' => $invitation->phone_masked,
                'role' => $invitation->role->value,
                'role_label' => $invitation->role->label($locale),
                'sent_at' => $invitation->created_at->toIso8601ZuluString(),
                'expires_at' => $invitation->expires_at->toIso8601ZuluString(),
            ])->values()->all();

        return [
            'business' => [
                'id' => $business->public_id,
                'name' => $business->name,
                'verified' => $business->verification_status === 'verified',
                'shop' => $open ? $this->members->find($business->owner_user_id)?->publicId : null,
            ],
            'role' => $own->role,
            'role_label' => $own->teamRole()->label($locale),
            'can_manage' => $owner,
            'can_invite' => $owner && $open && ManageTeam::seatsTaken($business->id) < $max,
            'members' => $members,
            'invitations' => $invitations,
            'roles' => array_map(static fn (TeamRole $role): array => ['value' => $role->value, 'label' => $role->label($locale), 'help' => $role->help($locale)], TeamRole::cases()),
            'max_members' => $max,
            'invitation_days' => max(1, (int) config('members.team.invitation_days')),
        ];
    }

    /**
     * The invitations waiting for a member, as they see them.
     *
     * @param  iterable<BusinessInvitation>  $invitations
     * @param  array<string, string>  $numbers  the member's verified numbers by their keyed hash
     * @return list<array<string, mixed>>
     */
    public function invitations(iterable $invitations, array $numbers, Locale $locale): array
    {
        $list = [];
        foreach ($invitations as $invitation) {
            $owner = $this->members->find($invitation->business->owner_user_id);
            $list[] = [
                'id' => $invitation->public_id,
                'business' => $invitation->business->name,
                'shop' => $owner?->publicId,
                'role' => $invitation->role->value,
                'role_label' => $invitation->role->label($locale),
                'role_help' => $invitation->role->help($locale),
                'phone' => PhoneNumber::parse($numbers[$invitation->phone_hash] ?? '')?->masked() ?? $invitation->phone_masked,
                'sent_at' => $invitation->created_at->toIso8601ZuluString(),
                'expires_at' => $invitation->expires_at->toIso8601ZuluString(),
            ];
        }

        return $list;
    }

    /** The member's first verified number, masked: 077 ••• 4567. */
    private static function masked(MemberData $member): ?string
    {
        $first = array_values($member->verifiedPhones)[0] ?? null;

        return $first === null ? null : PhoneNumber::parse($first)?->masked();
    }
}
