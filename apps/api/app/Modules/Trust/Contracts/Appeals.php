<?php

declare(strict_types=1);

namespace App\Modules\Trust\Contracts;

use App\Shared\Http\ApiException;
use App\Shared\Table\TableQuery;
use App\Shared\Table\TableResult;
use Illuminate\Validation\ValidationException;

/**
 * Appeals (K-2-19, data/policy APPEALS): a seller may appeal a return or removal once, within the
 * days in config/moderation.php, unless its rule is not appealed this way (L01, A02). A different
 * staff member decides: uphold (the decision stands, with a sentence for the seller) or overturn
 * (the ad goes live). An appeal whose ad moved on first (fixed, deleted, or undone by a second
 * look) is withdrawn.
 */
interface Appeals
{
    /** The appeal of the seller's ad, as their status page shows it; null when the ad is not theirs. */
    public function forSeller(string $publicId, int $sellerId): ?SellerAppeal;

    /**
     * @throws ApiException not_found, appeal_not_allowed (409)
     * @throws ValidationException text
     */
    public function send(string $publicId, int $sellerId, string $text): SellerAppeal;

    /**
     * Appeals waiting for a decision, the oldest first.
     *
     * @return TableResult<array{id: int, listing_id: int, listing: string, title: string, decision: string, rule_code: string|null, decided_by: int, sent_at: string}>
     */
    public function waitingList(TableQuery $query): TableResult;

    public function waiting(): int;

    /**
     * One appeal with the decision it is about.
     *
     * @return array{id: int, status: string, text: string, sent_at: string, decided_at: string|null, outcome_note: string|null, reviewed_by: int|null, listing_id: int, listing: string, title: string, seller_id: int, decision: array{outcome: string, rule_code: string|null, note_to_seller: string|null, internal_note: string|null, staff_id: int, at: string}}|null
     */
    public function find(int $appealId): ?array;

    /**
     * The decision stands; the note tells the seller why.
     *
     * @throws ApiException not_found, appeal_decided (409), appeal_own_decision (403)
     * @throws ValidationException note
     */
    public function uphold(int $appealId, int $staffId, string $note): void;

    /**
     * The decision was wrong: the ad goes live, and the note tells the seller.
     *
     * @throws ApiException not_found, appeal_decided (409), appeal_own_decision (403)
     * @throws ValidationException note
     */
    public function overturn(int $appealId, int $staffId, string $note): void;
}
