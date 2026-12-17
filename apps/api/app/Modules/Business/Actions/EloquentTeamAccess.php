<?php

declare(strict_types=1);

namespace App\Modules\Business\Actions;

use App\Modules\Business\Models\BusinessLead;
use App\Modules\Business\Models\BusinessMember;
use App\Shared\Teams\TeamAccess;
use App\Shared\Teams\TeamConversation;
use App\Shared\Teams\TeamScope;
use Illuminate\Database\Eloquent\Builder;

/**
 * Business's answer to Messaging about who answers a business's buyers (K-5-04; TeamAccess): the
 * owner and managers every conversation about the team's ads, an agent those on their own ads and
 * those whose lead is given to them [A]. Only in a verified, open business, while business
 * accounts are on, about the ad of someone still in its team.
 */
final readonly class EloquentTeamAccess implements TeamAccess
{
    public function __construct(private TeamSeats $seats) {}

    public function businessFor(int $sellerId): ?int
    {
        return $this->seats->businessOf($sellerId)?->id;
    }

    public function mayAnswer(int $memberId, TeamConversation $conversation): bool
    {
        if ($memberId === $conversation->buyerId) {
            return false;
        }
        $seat = $this->seats->of($memberId);
        if ($seat === null || $seat->business->id !== $conversation->businessId || ! in_array($conversation->sellerId, $seat->team, true)) {
            return false;
        }
        if ($seat->seesAll() || $conversation->sellerId === $memberId) {
            return true;
        }

        return self::lead($conversation)->where('assigned_member_id', $memberId)->exists();
    }

    public function scopeOf(int $memberId): ?TeamScope
    {
        $seat = $this->seats->of($memberId);
        if ($seat === null) {
            return null;
        }
        if ($seat->seesAll()) {
            return new TeamScope($seat->business->id, $seat->team, []);
        }
        /** @var list<string> $refs */
        $refs = BusinessLead::query()->where('business_id', $seat->business->id)->where('assigned_member_id', $memberId)
            ->whereIn('seller_id', $seat->team)->whereNotNull('conversation_ref')
            ->pluck('conversation_ref')->map(static fn (mixed $ref): string => (string) $ref)->values()->all();

        return new TeamScope($seat->business->id, [], $refs);
    }

    public function answerers(TeamConversation $conversation): array
    {
        $business = $this->seats->open($conversation->businessId);
        if ($business === null) {
            return [];
        }
        $members = BusinessMember::query()->where('business_id', $business->id)->get(['user_id', 'role']);
        $inTeam = $members->pluck('user_id')->map(static fn (mixed $id): int => (int) $id)->all();
        if (! in_array($conversation->sellerId, $inTeam, true)) {
            return [];
        }
        $ids = $members->where('role', '!=', 'agent')->pluck('user_id')->map(static fn (mixed $id): int => (int) $id)->all();
        $assignee = self::lead($conversation)->value('assigned_member_id');
        if ($assignee !== null && in_array((int) $assignee, $inTeam, true)) {
            $ids[] = (int) $assignee;
        }

        return array_values(array_diff(array_unique($ids), [$conversation->sellerId, $conversation->buyerId]));
    }

    /** @return Builder<BusinessLead> */
    private static function lead(TeamConversation $conversation): Builder
    {
        return BusinessLead::query()->where('business_id', $conversation->businessId)
            ->where('listing_id', $conversation->listingId)->where('buyer_id', $conversation->buyerId);
    }
}
