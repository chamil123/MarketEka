<?php

declare(strict_types=1);

namespace App\Shared\Privacy\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/** A member's copy of their data can be downloaded (K-4-18). Notifications tells them. */
final readonly class DataExportReady implements ShouldDispatchAfterCommit
{
    public function __construct(
        public int $memberId,
        public string $requestPublicId,
    ) {}
}
