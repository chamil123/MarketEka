<?php

declare(strict_types=1);

namespace App\Modules\Business\Contracts;

/** What changed in a business's team (K-5-02), as TeamChanged announces it. */
enum TeamChange: string
{
    /** The owner invited a number that a member holds: that member is told. */
    case Invited = 'invited';
    /** A member accepted an invitation: the owner is told. */
    case Joined = 'joined';
    /** A member left the team, or closed their account: the owner is told. */
    case Left = 'left';
    /** The owner removed a member, or the business closed: the member is told. */
    case Removed = 'removed';
    /** The owner gave a member another role: the member is told. */
    case RoleChanged = 'role_changed';
}
