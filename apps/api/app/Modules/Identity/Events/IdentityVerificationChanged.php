<?php

declare(strict_types=1);

namespace App\Modules\Identity\Events;

use App\Modules\Identity\Contracts\VerificationStatus;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/**
 * Staff decided a member's identity check, or withdrew it (K-5-10, ACC-08). Listings tells the
 * website the seller's ad pages changed (they show "ID checked"), Notifications tells the member.
 * Nothing else changes: the member's kind, limits and ads stay as they were.
 */
final readonly class IdentityVerificationChanged implements ShouldDispatchAfterCommit
{
    public function __construct(
        public int $memberId,
        public string $verificationId,
        public VerificationStatus $status,
    ) {}
}
