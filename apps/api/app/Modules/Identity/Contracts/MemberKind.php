<?php

declare(strict_types=1);

namespace App\Modules\Identity\Contracts;

/** Shown on every ad (07 §2.5, CAA direction): a private person or a trader. */
enum MemberKind: string
{
    case Private = 'private';
    case Trader = 'trader';
}
