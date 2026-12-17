<?php

declare(strict_types=1);

namespace App\Modules\Trust\Contracts;

/**
 * What counts in a seller's risk score (K-7-10). Each has its points, and its limits, in
 * config/risk.php (`seller.factors`), where one can be switched off.
 */
enum SellerRiskFactor: string
{
    /** The account was opened not long ago. */
    case NewAccount = 'new_account';
    /** None of the member's ads has been live. */
    case NoAdLiveYet = 'no_ad_live_yet';
    /** Strikes that count now (K-2-21). */
    case Strikes = 'strikes';
    /** Suspensions, blocks on new ads and bans not long ago, less those staff lifted. */
    case Sanctions = 'sanctions';
    /** Warnings not long ago. */
    case Warnings = 'warnings';
    /** Reports about the member that staff acted on, counted once per thing reported. */
    case ReportsUpheld = 'reports_upheld';
    /** The member's ads on which a risk rule fired lately (other than "new seller"). */
    case AdsHeld = 'ads_held';
    /** Staff checked the member's identity paper (K-5-10). */
    case IdentityChecked = 'identity_checked';
    /** A business staff verified from its papers (K-5-01). */
    case VerifiedBusiness = 'verified_business';
    /** A member for a long time, with ads that have been live and no strikes now. */
    case LongStanding = 'long_standing';
}
