<?php

declare(strict_types=1);

namespace App\Shared\Reviews;

/**
 * A seller's published reviews in brief (K-5-09): how many, and the average rating to one decimal
 * once there are at least `reviews.min_shown` of them (null before: one or two reviews say too
 * little to sum a seller up) [A].
 */
final readonly class RatingSummary
{
    public function __construct(
        public int $count,
        public ?float $average,
    ) {}

    /** @return array{count: int, average: float|null} */
    public function toArray(): array
    {
        return ['count' => $this->count, 'average' => $this->average];
    }
}
