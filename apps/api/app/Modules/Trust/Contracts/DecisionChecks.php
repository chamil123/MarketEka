<?php

declare(strict_types=1);

namespace App\Modules\Trust\Contracts;

use App\Shared\Http\ApiException;
use App\Shared\Table\TableQuery;
use App\Shared\Table\TableResult;
use Illuminate\Validation\ValidationException;

/**
 * Second looks (K-2-19, MODERATION.md §1.5, §2), each by someone other than whoever decided:
 *
 *   second_review  a removal under a severe rule: confirm it, or reverse it (the ad goes live)
 *   sample         an ad the risk rules approved: confirm it, or remove it with a rule
 */
interface DecisionChecks
{
    /**
     * Open second looks, the oldest first. Filter: `kind`.
     *
     * @return TableResult<array{id: int, kind: string, listing_id: int, listing: string, title: string, rule_code: string|null, decided_by: int|null, created_at: string}>
     */
    public function waitingList(TableQuery $query): TableResult;

    public function waiting(): int;

    /**
     * @return array{id: int, kind: string, status: string, note: string|null, checked_by: int|null, created_at: string, checked_at: string|null, listing_id: int, listing: string, title: string, listing_status: string, decision: array{outcome: string, rule_code: string|null, note_to_seller: string|null, internal_note: string|null, staff_id: int|null, at: string}}|null
     */
    public function find(int $checkId): ?array;

    /**
     * The decision was right.
     *
     * @throws ApiException not_found, check_done (409), check_own_decision (403)
     */
    public function confirm(int $checkId, int $staffId, ?string $note = null): void;

    /**
     * The decision was wrong. A severe removal is undone (the ad goes live, `note` says why); a
     * sampled ad is removed with `ruleCode`, `note` being what the seller reads.
     *
     * @throws ApiException not_found, check_done (409), check_own_decision (403), listing_move_not_allowed
     * @throws ValidationException note, rule_code
     */
    public function reverse(int $checkId, int $staffId, string $note, ?string $ruleCode = null): void;
}
