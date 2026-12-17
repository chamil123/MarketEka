<?php

declare(strict_types=1);

namespace App\Modules\Business\Http\Resources;

use App\Modules\Business\Actions\TeamSeat;
use App\Modules\Business\Contracts\TeamRole;
use App\Modules\Business\Models\BusinessMember;
use App\Modules\Identity\Contracts\Members;
use App\Shared\I18n\Locale;

/**
 * The people in a member's team with an active account, the owner first, then the managers and the
 * agents, each by the name they chose: who a lead can be given to (K-5-04) and whose ads can be
 * chosen in the team's ads (K-5-05).
 */
final readonly class TeamList
{
    public function __construct(private Members $members) {}

    /**
     * @return list<array{id: string, name: string|null, role: string, role_label: string, you: bool}>
     */
    public function of(TeamSeat $seat, Locale $locale): array
    {
        $order = [TeamRole::Owner->value => 0, TeamRole::Manager->value => 1, TeamRole::Agent->value => 2];
        $rows = BusinessMember::query()->where('business_id', $seat->business->id)->orderBy('created_at')->orderBy('id')->get()
            ->sortBy(static fn (BusinessMember $row): int => $order[$row->role] ?? 3)->values();
        $team = [];
        foreach ($rows as $row) {
            $member = $this->members->find($row->user_id);
            if ($member === null || ! $member->isActive()) {
                continue;
            }
            $team[] = [
                'id' => $member->publicId,
                'name' => $member->displayName,
                'role' => $row->role,
                'role_label' => $row->teamRole()->label($locale),
                'you' => $member->id === $seat->memberId,
            ];
        }

        return $team;
    }
}
