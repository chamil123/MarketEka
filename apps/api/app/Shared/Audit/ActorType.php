<?php

declare(strict_types=1);

namespace App\Shared\Audit;

/**
 * Who did something recorded in the audit log.
 */
enum ActorType: string
{
    case Staff = 'staff';
    case User = 'user';
    // Someone not signed in, for example a failed staff sign-in.
    case Guest = 'guest';
    // The application itself: scheduled jobs, commands, automatic decisions.
    case System = 'system';
}
