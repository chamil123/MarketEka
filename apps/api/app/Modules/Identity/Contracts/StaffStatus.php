<?php

declare(strict_types=1);

namespace App\Modules\Identity\Contracts;

/**
 * Only active staff can sign in. Staff rows are never deleted while audit entries refer to them
 * (11 §3), so someone who leaves is suspended.
 */
enum StaffStatus: string
{
    case Active = 'active';
    case Suspended = 'suspended';
}
