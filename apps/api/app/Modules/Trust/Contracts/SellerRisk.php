<?php

declare(strict_types=1);

namespace App\Modules\Trust\Contracts;

/**
 * A seller's risk score from plain rules (K-7-10, TRS-09; config/risk.php `seller`): points for
 * what is known about the account (how new it is, its strikes, sanctions, upheld reports, ads the
 * risk rules held) and against (identity checked, a verified business, a long clean record). No
 * model and nothing hidden: every line that counts is in the answer.
 *
 * It is for staff to read, on the member's page and beside an ad in review. It never holds an ad,
 * never touches an account and is never shown to members or buyers: people decide (BR6, BR7).
 * It is worked out when asked and stored nowhere.
 */
interface SellerRisk
{
    /** The member's score now; 0 with no lines for a member who does not exist. */
    public function of(int $memberId): SellerRiskScore;
}
