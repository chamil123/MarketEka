<?php

declare(strict_types=1);

namespace App\Modules\Trust\Events;

use App\Modules\Trust\Contracts\SanctionType;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/**
 * A sanction on a member was imposed, lifted, or ended on its date (K-2-21). Notifications tells
 * the member, by SMS too when they can no longer sign in to read it.
 */
final readonly class SanctionChanged implements ShouldDispatchAfterCommit
{
    public const string IMPOSED = 'imposed';

    public const string LIFTED = 'lifted';

    public const string ENDED = 'ended';

    public function __construct(
        public int $memberId,
        public int $sanctionId,
        public SanctionType $type,
        public string $change,
        public ?string $ruleCode,
        public ?CarbonImmutable $endsAt,
        /** A block on new ads that also takes the member's ads off the site (5 strikes). */
        public bool $pausesAds = false,
    ) {}
}
