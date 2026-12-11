<?php

declare(strict_types=1);

namespace App\Modules\Identity\Contracts;

enum SuspendOutcome: string
{
    case Suspended = 'suspended';
    case AlreadySuspended = 'already_suspended';
    case NotFound = 'not_found';
    case Self = 'self';
    // The account has a permission the person suspending it does not have.
    case Outranks = 'outranks';
}
