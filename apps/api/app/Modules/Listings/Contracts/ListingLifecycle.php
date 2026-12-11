<?php

declare(strict_types=1);

namespace App\Modules\Listings\Contracts;

use App\Shared\Http\ApiException;
use Illuminate\Validation\ValidationException;

/**
 * Moves of an ad that other modules make (K-2-01): staff decisions from the moderation console
 * (Trust, BackOffice) and the expiry of ads whose time is up. Staff approve, return or remove;
 * they never edit an ad (BR6). A return or removal names a published rule (BR7) and a reason,
 * and goes into the audit log.
 */
interface ListingLifecycle
{
    /**
     * An ad waiting for review goes live, for its category's lifetime (BR3).
     *
     * @throws ApiException not_found, listing_move_not_allowed
     */
    public function approve(string $publicId, int $staffId): void;

    /**
     * An ad waiting for review goes live without a person (K-2-17): the risk rules found nothing
     * to hold it for, its category is reviewed by risk, and automatic approval is switched on. The
     * history names the system, and the audit log records it.
     *
     * @throws ApiException not_found, listing_move_not_allowed
     */
    public function approveByRules(string $publicId): void;

    /**
     * An ad goes back to its seller to fix, with the rule it breaks and what to change.
     *
     * @throws ApiException not_found, listing_move_not_allowed
     * @throws ValidationException rule_code, reason
     */
    public function returnToSeller(string $publicId, int $staffId, string $ruleCode, string $reason): void;

    /**
     * An ad is taken off the site, with the rule it breaks.
     *
     * @throws ApiException not_found, listing_move_not_allowed
     * @throws ValidationException rule_code, reason
     */
    public function remove(string $publicId, int $staffId, string $ruleCode, string $reason): void;

    /**
     * A returned or removed ad goes live again, because an appeal or a second look found the
     * decision wrong (K-2-19). The reason is for the history and the audit log.
     *
     * @throws ApiException not_found, listing_move_not_allowed (the ad is neither returned nor removed)
     * @throws ValidationException reason (a full sentence)
     */
    public function reinstate(string $publicId, int $staffId, string $reason): void;

    /** Ends the ads whose time is up (live or paused). Returns how many. */
    public function expireDue(): int;
}
