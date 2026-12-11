<?php

declare(strict_types=1);

namespace App\Modules\Business\Contracts;

use Carbon\CarbonImmutable;

/** A business as other modules see it (K-5-01): who owns it, what it is, whether it is verified. */
final readonly class BusinessData
{
    public function __construct(
        public int $id,
        public string $publicId,
        public int $ownerId,
        public string $name,
        public BusinessType $type,
        public string $registrationNo,
        public ?int $cityId,
        /** none, pending, verified, rejected or revoked */
        public string $verification,
        public ?CarbonImmutable $verifiedAt,
        /** active or closed */
        public string $status,
    ) {}
}
