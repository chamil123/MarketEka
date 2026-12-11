<?php

declare(strict_types=1);

namespace App\Modules\Business\Contracts;

/** Looks businesses up for other modules (the back office's verification screens, K-5-01). */
interface Businesses
{
    public function find(int $id): ?BusinessData;

    /** The business a member owns, if any. */
    public function ownedBy(int $memberId): ?BusinessData;
}
