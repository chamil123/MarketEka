<?php

declare(strict_types=1);

namespace App\Modules\Trust\Contracts;

use App\Shared\Http\ApiException;
use Illuminate\Validation\ValidationException;

/**
 * Sanctions on member accounts (K-2-21, ADM-03, MODERATION.md §4). Staff warn, suspend (for some
 * days or until lifted) and ban, each under a published rule and with a reason; they lift with a
 * reason. Trust also imposes some itself: a block on new ads when strikes reach a threshold, and a
 * suspension when an ad is removed under a severe rule, until the second look. Every change is
 * audited, and the account's status, its block on new ads and its ads' visibility follow at once.
 *
 * Permissions are the screens' to check: users.sanction to warn and suspend, users.ban to ban and
 * to lift a ban.
 */
interface Sanctions
{
    /**
     * The member's sanctions, the newest first.
     *
     * @return list<SanctionData>
     */
    public function of(int $memberId): array;

    public function find(int $sanctionId): ?SanctionData;

    public function strikes(int $memberId): Strikes;

    /**
     * @throws ApiException not_found
     * @throws ValidationException rule_code, reason
     */
    public function warn(int $memberId, int $staffId, string $ruleCode, string $reason): void;

    /**
     * @param  int|null  $days  null: until lifted
     *
     * @throws ApiException not_found
     * @throws ValidationException rule_code, reason, days
     */
    public function suspend(int $memberId, int $staffId, string $ruleCode, string $reason, ?int $days): void;

    /**
     * @throws ApiException not_found
     * @throws ValidationException rule_code, reason
     */
    public function ban(int $memberId, int $staffId, string $ruleCode, string $reason): void;

    /**
     * @throws ApiException not_found, sanction_not_active (409)
     * @throws ValidationException reason
     */
    public function lift(int $sanctionId, int $staffId, string $reason): void;

    /** Ends the suspensions whose date has come, so their accounts are active again. Returns how many. */
    public function endExpired(): int;
}
