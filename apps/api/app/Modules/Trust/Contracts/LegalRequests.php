<?php

declare(strict_types=1);

namespace App\Modules\Trust\Contracts;

use App\Shared\Http\ApiException;
use App\Shared\Table\TableQuery;
use App\Shared\Table\TableResult;
use Illuminate\Validation\ValidationException;

/**
 * Requests from the police, a court or another authority (K-4-20, TRS-12; MODERATION.md §6), for
 * the back office. They go to the owner: only `legal.handle` (the super administrator) sees them.
 *
 * - A request is entered as it came: who asked, their reference, how and when it arrived, what it
 *   asks (as written) and what it names: members, ads, conversations, by their public references.
 *   It is due a set time after it was received, by kind (config moderation.legal_requests).
 * - Legal hold: from the start, nothing a request names is deleted by the retention job until its
 *   hold ends (by default `hold_days` later). A member named is held whole: their account is not
 *   erased, nor their ads, conversations, sign-ins or safety records. Staff extend or release a
 *   hold, with a reason.
 * - Takedown: an ad named comes off the site through Moderation under L01, with a sentence for the
 *   seller; L01 is not appealed and is no strike. Each takedown is logged on its request: the
 *   takedown log.
 * - Disclosure: a copy of a member's data, as their own copy (K-4-18), prepared for the authority.
 *   The member is not told. Downloading it needs a reason, like any copy.
 * - Answered or refused, with what was given or why not.
 *
 * Every step goes into the audit log. A request is kept 7 years after it was closed, and never
 * while its hold lasts.
 */
interface LegalRequests
{
    /**
     * Open requests first, by due date. Filters `status`, `kind`; sorts `due_at` (the default),
     * `received_at`.
     *
     * @return TableResult<array{id: string, kind: string, authority: string, reference: string, status: string, received_at: string, due_at: string, overdue: bool, hold_until: string|null, held: bool, targets: int}>
     */
    public function list(TableQuery $query): TableResult;

    /**
     * One request, with what it names and what was done to each.
     *
     * @return array{id: string, kind: string, authority: string, reference: string, status: string, received_via: string, received_at: string, due_at: string, overdue: bool, hold_until: string|null, held: bool, scope: string, staff_id: int, handled_by: int|null, handled_at: string|null, response_summary: string|null, created_at: string, targets: list<array{id: int, type: string, target_id: int, reference: string, acted_at: string|null, acted_by: int|null, copy: string|null}>}|null
     */
    public function find(string $publicId): ?array;

    /**
     * Enters a request, and holds what it names. `received_at` is a date or a date and time in
     * Sri Lanka; `hold_until` a date in Sri Lanka, or null for the default hold.
     *
     * @param  array{kind: string, authority: string, reference: string, received_via: string, received_at: string, scope: string, hold_until?: string|null, targets: list<array{type: string, reference: string}>}  $input
     * @return string the request's public id
     *
     * @throws ValidationException kind, authority, reference, received_via, received_at, scope, hold_until, targets
     */
    public function open(array $input, int $staffId): string;

    /**
     * Names one more member, ad or conversation, while the request is open.
     *
     * @throws ApiException not_found, legal_request_closed
     * @throws ValidationException type, reference
     */
    public function addTarget(string $publicId, string $type, string $reference, int $staffId): void;

    /**
     * Sets the end of the hold (a date in Sri Lanka): to extend or shorten it.
     *
     * @throws ApiException not_found
     * @throws ValidationException hold_until, reason
     */
    public function hold(string $publicId, string $until, int $staffId, string $reason): void;

    /**
     * Ends the hold now: what it named follows its periods again.
     *
     * @throws ApiException not_found
     * @throws ValidationException reason
     */
    public function release(string $publicId, int $staffId, string $reason): void;

    /**
     * Takes a named ad off the site under L01, with a sentence for the seller.
     *
     * @throws ApiException not_found, legal_request_closed, legal_target_done, listing_move_not_allowed
     * @throws ValidationException reason
     */
    public function takeDown(string $publicId, int $targetId, int $staffId, string $sentence): void;

    /**
     * Prepares a copy of a named member's data for the authority, in the queue.
     *
     * @return string the copy's data request id
     *
     * @throws ApiException not_found, legal_request_closed, data_request_open
     */
    public function disclose(string $publicId, int $targetId, int $staffId): string;

    /**
     * Answers or refuses the request, with what was given or why not.
     *
     * @throws ApiException not_found, legal_request_closed
     * @throws ValidationException response_summary
     */
    public function close(string $publicId, LegalRequestStatus $outcome, string $summary, int $staffId): void;

    /**
     * The takedown log: every ad taken down under a legal request, the latest first.
     *
     * @return TableResult<array{request: string, authority: string, reference: string, ad: string, ad_id: int, acted_at: string, acted_by: int|null}>
     */
    public function takedowns(TableQuery $query): TableResult;

    /** How many requests wait for an answer. */
    public function waiting(): int;
}
