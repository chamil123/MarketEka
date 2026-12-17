<?php

declare(strict_types=1);

namespace App\Modules\Business\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A business's team as one of its members sees it (K-5-02), worded in the request's language.
 */
final class TeamResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var array{business: array{id: string, name: string, verified: bool, shop: string|null}, role: string, role_label: string, can_manage: bool, can_invite: bool, members: list<array<string, mixed>>, invitations: list<array<string, mixed>>, roles: list<array{value: string, label: string, help: string}>, max_members: int, invitation_days: int} $team */
        $team = $this->resource;

        return [
            /** @var array{id: string, name: string, verified: bool, shop: string|null} The business: its name as staff verified it, and its shop page's id (/shop/{id}) while it is verified and open. */
            'business' => $team['business'],
            /** @var 'owner'|'manager'|'agent' The member's own role. */
            'role' => (string) $team['role'],
            'role_label' => (string) $team['role_label'],
            // The member is the owner: they may give roles, remove members and cancel invitations.
            'can_manage' => (bool) $team['can_manage'],
            // The owner may invite now: the business is verified and open, and the team has room.
            'can_invite' => (bool) $team['can_invite'],
            /** @var list<array{id: string, name: string|null, phone: string|null, role: 'owner'|'manager'|'agent', role_label: string, joined_at: string|null, you: bool}> The owner first, then managers and agents. `phone` is their number masked (077 ••• 4567); `name` null: none given. */
            'members' => $team['members'],
            /** @var list<array{id: string, phone: string, role: 'manager'|'agent', role_label: string, sent_at: string, expires_at: string}> Invitations waiting for an answer, by masked number: for the owner only (empty for others). */
            'invitations' => $team['invitations'],
            /** @var list<array{value: 'owner'|'manager'|'agent', label: string, help: string}> Every role and what it may do. */
            'roles' => $team['roles'],
            // At most this many people, the owner and the invitations waiting included (the plan's number once plan limits are on).
            'max_members' => (int) $team['max_members'],
            // Days an invitation waits for an answer.
            'invitation_days' => (int) $team['invitation_days'],
        ];
    }
}
