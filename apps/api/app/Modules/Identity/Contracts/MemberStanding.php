<?php

declare(strict_types=1);

namespace App\Modules\Identity\Contracts;

use App\Shared\Http\ApiException;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * What an account may do, as Trust's sanctions decide it (K-2-21): its status and a block on
 * new ads. Identity applies them; it does not decide them. Ending a member's sessions and releasing
 * a number are also here, for support (users.sessions_reset).
 */
interface MemberStanding
{
    /**
     * Active, suspended or banned. A member who is no longer active is signed out of every
     * device at once, and cannot sign in again (PhoneSignIn) until active.
     *
     * @throws \InvalidArgumentException for Deleted: closing an account is the member's own act (K-4-18)
     */
    public function setStatus(int $memberId, MemberStatus $status): void;

    /** No new ads until then; null: no block. */
    public function blockPosting(int $memberId, ?CarbonImmutable $until): void;

    /** Signs the member out of every device (a stolen phone, a shared computer). Audited with the reason. Returns how many. */
    public function endSessions(int $memberId, int $staffId, string $reason): int;

    /**
     * Takes a number off the account, for someone who now holds it (a number that changed hands).
     * It can no longer sign in to the account and leaves the member's ads; the member is told.
     * Audited with the reason (at least 10 characters).
     *
     * @param  string  $phone  as typed: 077 123 4567
     *
     * @throws ApiException not_found, phone_not_found (404)
     * @throws ValidationException reason too short
     */
    public function releasePhone(int $memberId, string $phone, int $staffId, string $reason): void;
}
