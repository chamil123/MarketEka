<?php

declare(strict_types=1);

namespace App\Modules\Identity\Contracts;

use App\Shared\Http\ApiException;
use App\Shared\Table\TableQuery;
use App\Shared\Table\TableResult;

/**
 * Verifying businesses (K-5-01, BIZ-01; 11 §3 `user_verifications`). Business sends a member's
 * papers here; the back office lists them, shows them to staff, and records the decision. Every
 * decision is audited and announced (BusinessVerificationChanged): Business marks the business,
 * Listings marks the seller's ads, Notifications tells the member.
 *
 * The photos are cleaned like ad photos (ImageProcessor: no metadata, no location) before staff
 * see them, are never shown to anyone else, and are deleted 30 days after the decision.
 */
interface Verifications
{
    /**
     * Sends a business's papers to be checked.
     *
     * @param  list<string>  $photos  the photos' bytes (JPEG, PNG or WebP), at most members.verification.max_documents
     *
     * @throws ApiException verification_pending (409): one is already waiting
     */
    public function submitBusiness(int $memberId, int $businessId, string $name, VerificationDocument $document, ?string $numberEnd, array $photos): VerificationData;

    /** The member's latest business verification, whatever its status. */
    public function latestFor(int $memberId): ?VerificationData;

    public function find(string $publicId): ?VerificationData;

    /**
     * Verifications for the back office's queue, the oldest first; filter `status` (default pending).
     *
     * @return TableResult<VerificationData>
     */
    public function list(TableQuery $query): TableResult;

    /** How many wait for staff. */
    public function waiting(): int;

    /** A cleaned photo's bytes (WebP), or null when it is not ready or was deleted. Staff only. */
    public function document(string $publicId, int $index): ?string;

    /**
     * Records that a staff member opened the papers (audited, as for a member's account).
     */
    public function viewed(string $publicId, int $staffId): void;

    /** @throws ApiException verification_decided (409) */
    public function approve(string $publicId, int $staffId, ?string $note): VerificationData;

    /** @throws ApiException verification_decided (409) */
    public function reject(string $publicId, int $staffId, VerificationRejection $reason, ?string $note): VerificationData;

    /**
     * Takes the badge away from a verified business (fraud, closed business). A reason is required.
     *
     * @throws ApiException verification_not_approved (409)
     */
    public function revoke(string $publicId, int $staffId, string $reason): VerificationData;
}
