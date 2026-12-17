<?php

declare(strict_types=1);

namespace App\Shared\Teams;

/**
 * The business conversations a team member may answer besides their own (K-5-04): those of the
 * business about the ads of `sellerIds` (every member's, for the owner and managers; none for an
 * agent), and those by public id in `conversationRefs` (the leads assigned to them).
 */
final readonly class TeamScope
{
    /**
     * @param  list<int>  $sellerIds
     * @param  list<string>  $conversationRefs
     */
    public function __construct(
        public int $businessId,
        public array $sellerIds,
        public array $conversationRefs,
    ) {}

    public function isEmpty(): bool
    {
        return $this->sellerIds === [] && $this->conversationRefs === [];
    }
}
