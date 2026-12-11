<?php

declare(strict_types=1);

namespace App\Modules\Trust\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/**
 * A member reported something (K-4-07): for the reports queue, and the acknowledgement in the
 * reporter's notification centre (K-4-08).
 */
final readonly class ReportFiled implements ShouldDispatchAfterCommit
{
    public function __construct(
        public int $reportId,
        public int $reporterId,
        /** A ReportTarget value. */
        public string $targetType,
        public int $targetId,
        public int $subjectId,
        /** A ReportReason value. */
        public string $reason,
        /** The report's reference, as the reporter was given it. */
        public string $reportPublicId = '',
        /** What was reported, by its public id (a conversation's or an ad's), for the notice's link. */
        public string $targetPublicId = '',
    ) {}
}
