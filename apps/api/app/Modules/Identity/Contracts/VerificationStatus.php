<?php

declare(strict_types=1);

namespace App\Modules\Identity\Contracts;

/**
 * Where a member's verification stands (K-5-01; 11 §3 `user_verifications`): waiting for staff,
 * approved, not approved, withdrawn by staff after approval, or ended when the member closed
 * their account while it waited.
 */
enum VerificationStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Revoked = 'revoked';
    case Withdrawn = 'withdrawn';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $status): string => $status->value, self::cases());
    }

    /** Staff decided it: approved, not approved, or approved and then withdrawn. */
    public function decided(): bool
    {
        return in_array($this, [self::Approved, self::Rejected, self::Revoked], true);
    }
}
