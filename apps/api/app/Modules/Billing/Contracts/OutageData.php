<?php

declare(strict_types=1);

namespace App\Modules\Billing\Contracts;

use Carbon\CarbonImmutable;

/** An outage staff recorded (K-6-08), and what it gave back. */
final readonly class OutageData
{
    public function __construct(
        public string $publicId,
        /** site or search */
        public string $what,
        public CarbonImmutable $startsAt,
        public CarbonImmutable $endsAt,
        public string $reason,
        public int $recordedBy,
        public int $boostsExtended,
        public int $bumpsRepeated,
        public CarbonImmutable $createdAt,
    ) {}
}
