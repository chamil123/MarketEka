<?php

declare(strict_types=1);

namespace App\Modules\Identity\Contracts;

/** How a member's device is signed in: a website session (cookie) or an app (token). */
enum DeviceKind: string
{
    case Web = 'web';
    case App = 'app';
}
