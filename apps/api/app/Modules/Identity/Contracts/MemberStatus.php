<?php

declare(strict_types=1);

namespace App\Modules\Identity\Contracts;

/** A member account's state (11 §3). Only active members can sign in. */
enum MemberStatus: string
{
    case Active = 'active';
    case Suspended = 'suspended';
    case Banned = 'banned';
    case Deleted = 'deleted';
}
