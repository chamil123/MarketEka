<?php

declare(strict_types=1);

namespace App\Modules\Trust\Contracts;

use App\Shared\Http\ApiException;
use App\Shared\Table\TableQuery;
use App\Shared\Table\TableResult;
use Illuminate\Validation\ValidationException;

/**
 * The reports queue (K-4-08, TRS-01; data/policy MODERATION.md §2), for the back office.
 *
 * Reports are read by the thing reported: every open report on the same conversation or ad about
 * the same member is one case, known by any of its reports' references. Severe reasons first
 * (scams in progress, threats, what may not be sold), then the longest waiting.
 *
 * A decision closes every open report of the case, and each reporter is told whether action was
 * taken (`ReportClosed`), never what:
 *
 * - dismiss: no rule was broken;
 * - action: a rule was broken, and staff acted on the member through their page (warn, suspend,
 *   ban: Sanctions);
 * - removeAd: a reported ad comes off the site under a rule, with a sentence for the seller,
 *   through Moderation (the decision is recorded, with its strike).
 *
 * Each decision is audited, with the internal note as its reason.
 */
interface ReportDesk
{
    /** At most this many messages of a reported conversation are shown, the latest. */
    public const int TRANSCRIPT = 300;

    /**
     * Open cases, severe first, then the longest waiting. Filter `target` (conversation, ad);
     * sorts `priority` (the default), `first_at`, `reports`.
     *
     * @return TableResult<array{id: string, target: string, target_id: int, subject_id: int, reasons: list<string>, reports: int, severe: bool, first_at: string, last_at: string}>
     */
    public function waitingList(TableQuery $query): TableResult;

    /** How many cases wait for a decision. */
    public function waiting(): int;

    /**
     * The case of one report: what was reported, about whom, and its reports, the newest first
     * (open and decided, the latest 50).
     *
     * @return array{id: string, target: string, target_id: int, subject_id: int, open: bool, reports: list<array{id: string, reporter_id: int, reason: string, details: string|null, details_script: string|null, message: string|null, status: string, rule_code: string|null, outcome_note: string|null, handled_by: int|null, handled_at: string|null, created_at: string}>}|null
     */
    public function find(string $publicId): ?array;

    /**
     * Reports against a member: still open, made in the last year, and acted on (kept 3 years).
     *
     * @return array{open: int, year: int, actioned: int}
     */
    public function against(int $memberId): array;

    /**
     * No rule was broken. Returns how many reports it closed.
     *
     * @throws ApiException not_found, report_decided (409)
     * @throws ValidationException note
     */
    public function dismiss(string $publicId, int $staffId, ?string $note): int;

    /**
     * A rule was broken and staff acted on it. Returns how many reports it closed.
     *
     * @throws ApiException not_found, report_decided (409)
     * @throws ValidationException rule_code, note
     */
    public function action(string $publicId, int $staffId, string $ruleCode, ?string $note): int;

    /**
     * The reported ad comes off the site under a rule (Moderation's removal), and the case
     * closes as acted on. Returns how many reports it closed.
     *
     * @throws ApiException not_found, report_decided (409), listing_move_not_allowed (409)
     * @throws ValidationException rule_code, reason, note
     */
    public function removeAd(string $publicId, int $staffId, string $ruleCode, string $noteToSeller, ?string $internalNote): int;
}
