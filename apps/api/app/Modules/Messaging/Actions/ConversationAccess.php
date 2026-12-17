<?php

declare(strict_types=1);

namespace App\Modules\Messaging\Actions;

use App\Modules\Messaging\Models\Conversation;
use App\Shared\Teams\TeamAccess;
use App\Shared\Teams\TeamScope;
use Illuminate\Database\Eloquent\Builder;

/**
 * Who may read and write in a conversation (K-4-01, K-5-04): its buyer, its seller, and, about an
 * ad of a business's team, the members of the team that Business's TeamAccess lets answer it (the
 * owner and managers always, an agent on their own ads and the leads assigned to them). Asked
 * again at every request, so a member who leaves a team loses access at once.
 */
final readonly class ConversationAccess
{
    public function __construct(private TeamAccess $teams) {}

    /** The member may read and write in it. */
    public function allows(Conversation $conversation, int $memberId): bool
    {
        if ($conversation->hasMember($memberId)) {
            return true;
        }
        $team = $conversation->forTeam();

        return $team !== null && $this->teams->mayAnswer($memberId, $team);
    }

    /** The business conversations the member may answer besides their own; null when none. */
    public function scopeOf(int $memberId): ?TeamScope
    {
        $scope = $this->teams->scopeOf($memberId);

        return $scope === null || $scope->isEmpty() ? null : $scope;
    }

    /**
     * Narrows a query of conversations to those the member may open: their own, and the business
     * conversations of `$scope`.
     *
     * @param  Builder<Conversation>  $query
     * @return Builder<Conversation>
     */
    public static function visible(Builder $query, int $memberId, ?TeamScope $scope): Builder
    {
        return $query->where(static function (Builder $q) use ($memberId, $scope): void {
            $q->where('buyer_id', $memberId)->orWhere('seller_id', $memberId);
            if ($scope !== null) {
                $q->orWhere(static fn (Builder $team) => self::team($team, $scope));
            }
        });
    }

    /**
     * Narrows a query to the conversations the member reads on the seller's side: as their seller,
     * or for their business's team.
     *
     * @param  Builder<Conversation>  $query
     * @return Builder<Conversation>
     */
    public static function sellerSide(Builder $query, int $memberId, ?TeamScope $scope): Builder
    {
        return $query->where('buyer_id', '!=', $memberId)->where(static function (Builder $q) use ($memberId, $scope): void {
            $q->where('seller_id', $memberId);
            if ($scope !== null) {
                $q->orWhere(static fn (Builder $team) => self::team($team, $scope));
            }
        });
    }

    /**
     * Everyone a change in the conversation concerns: both sides and, about a business's ad, the
     * team members who may answer it (for live updates).
     *
     * @return list<int>
     */
    public function audience(Conversation $conversation): array
    {
        $team = $conversation->forTeam();
        $members = [$conversation->buyer_id, $conversation->seller_id, ...($team === null ? [] : $this->teams->answerers($team))];

        return array_values(array_unique($members));
    }

    /**
     * @param  Builder<Conversation>  $query
     */
    private static function team(Builder $query, TeamScope $scope): void
    {
        $query->where('business_id', $scope->businessId)->where(static fn (Builder $q) => $q
            ->whereIn('seller_id', $scope->sellerIds)
            ->orWhereIn('public_id', $scope->conversationRefs));
    }
}
