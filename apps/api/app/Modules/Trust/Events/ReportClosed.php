<?php

declare(strict_types=1);

namespace App\Modules\Trust\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/**
 * A moderator decided a member's report (K-4-08), one event per report: the reporter is told
 * whether action was taken, never what it was.
 */
final readonly class ReportClosed implements ShouldDispatchAfterCommit
{
    public function __construct(
        public int $reportId,
        /** The report's reference, as the reporter was given it. */
        public string $reportPublicId,
        public int $reporterId,
        /** A ReportTarget value. */
        public string $targetType,
        /** What was reported, by its public id, for the notice's link; '' when it is gone. */
        public string $targetPublicId,
        /** A rule was found broken and acted on; otherwise dismissed. */
        public bool $actioned,
    ) {}
}
