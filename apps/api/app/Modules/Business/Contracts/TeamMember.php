<?php

declare(strict_types=1);

namespace App\Modules\Business\Contracts;

use Carbon\CarbonImmutable;

/** A member of a business's team, as other modules see them (K-5-02: the back office's business page). */
final readonly class TeamMember
{
    public function __construct(
        public int $memberId,
        public TeamRole $role,
        public ?CarbonImmutable $joinedAt,
    ) {}
}
