<?php

declare(strict_types=1);

namespace App\Modules\Trust\Contracts;

/**
 * Staff decisions on reviews (K-5-09), for the back office. A held review is published or hidden;
 * a reported one is kept (the reports are cleared) or hidden; a hidden one may be published again.
 * Hiding names a review rule code (R01–R04) and a reason. Every decision is audited. Nothing here
 * changes a review's words or rating (BR6).
 */
interface ReviewModeration
{
    /** The queues: held (waiting for a person), reported, hidden. */
    public const array QUEUES = ['held', 'reported', 'hidden'];

    /**
     * One page of a queue, the oldest first for held and reported, the latest first for hidden;
     * and how many each queue holds.
     *
     * @return array{rows: list<StaffReview>, page: int, last_page: int, total: int, counts: array<string, int>}
     */
    public function queue(string $queue, int $page, int $perPage): array;

    /** Puts a held or hidden review on the site; clears its reports. */
    public function publish(string $publicId, int $staffId): void;

    /** Takes a review off the site under a review rule code, with the staff member's reason. */
    public function hide(string $publicId, string $ruleCode, string $reason, int $staffId): void;

    /** Keeps a reported review on the site: its reports are cleared. */
    public function keep(string $publicId, int $staffId): void;
}
