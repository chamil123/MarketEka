<?php

declare(strict_types=1);

namespace App\Modules\Trust\Contracts;

/**
 * What a sanction does to an account (K-2-21, MODERATION.md §4):
 *
 *   warning        recorded on the account; nothing else changes
 *   posting_block  no new ads until a date (strikes); the account and its ads stay
 *   suspension     signed out, cannot sign in, ads held off the site, until a date or lifted
 *   ban            as a suspension, with no end; its numbers cannot open a new account
 */
enum SanctionType: string
{
    case Warning = 'warning';
    case PostingBlock = 'posting_block';
    case Suspension = 'suspension';
    case Ban = 'ban';
}
