<?php

declare(strict_types=1);

namespace App\Modules\Trust\Contracts;

use App\Shared\Http\ApiException;
use Illuminate\Validation\ValidationException;

/**
 * Staff decisions on ads (K-2-19, for the back office): approve, return with a rule the seller can
 * fix, or remove with a rule. Each goes through Listings' status machine (history and audit log)
 * and is recorded in `moderation_decisions` with the queue, the time waited, what the risk rules
 * had found and an internal note. A removal under a severe rule waits for a second staff member.
 * Nothing here changes what an ad says (BR6).
 */
interface Moderation
{
    /** @throws ApiException not_found, listing_move_not_allowed */
    public function approve(string $publicId, int $staffId, ?string $internalNote = null): void;

    /**
     * @throws ApiException not_found, listing_move_not_allowed
     * @throws ValidationException rule_code, reason
     */
    public function returnToSeller(string $publicId, int $staffId, string $ruleCode, string $reason, ?string $internalNote = null): void;

    /**
     * Removes an ad waiting for review, or one already on the site.
     *
     * @throws ApiException not_found, listing_move_not_allowed
     * @throws ValidationException rule_code, reason
     */
    public function remove(string $publicId, int $staffId, string $ruleCode, string $reason, ?string $internalNote = null): void;
}
