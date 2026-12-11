<?php

declare(strict_types=1);

namespace App\Modules\Identity\Contracts;

/**
 * Staff roles (08 §10). A staff member may hold several. Finance arrives with payments in R2.
 */
enum StaffRole: string
{
    case Moderator = 'moderator';
    case Support = 'support';
    case ContentManager = 'content_manager';
    case Administrator = 'administrator';
    case SuperAdministrator = 'super_administrator';

    /** How many staff members may hold the role at once; null = no limit (08 §10: at most two super administrators). */
    public function maxHolders(): ?int
    {
        return $this === self::SuperAdministrator ? 2 : null;
    }
}
