<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Risk rules at posting (K-2-17, TRS-03; 05 §E layer 2; MODERATION.md §2)
|--------------------------------------------------------------------------
|
| Each time an ad is sent for review, the Trust module reads it against these rules. A rule that
| fires holds the ad for a person: it never rejects one (BR6, BR7: people decide, with a rule
| code). Its weight adds to the ad's risk score (0–100), and its queue says where the ad waits:
| `high_risk` first, then `new_seller`; an ad nothing fired on waits in `standard`, or goes live
| on its own when the `auto_approve` flag is on and its category is reviewed by risk.
|
| The numbers are starting points [A], to adjust from the closed beta (how many held ads were
| fine). `enabled => false` switches one rule off without a deployment of code.
|
| The screening terms are data, not configuration: data/policy (screening_terms), loaded by
| `catalogue:import`.
*/

return [
    'rules' => [
        // A word from the policy pack's list (weapons, drugs, "advance to reserve"…).
        'screening_term' => ['enabled' => true, 'weight' => 50, 'queue' => 'high_risk'],
        // A phone number or an e-mail address in the title or description (07 §5, C06).
        'contact_in_text' => ['enabled' => true, 'weight' => 30, 'queue' => 'high_risk'],
        // A web address in the title or description (07 §5, C06).
        'link_in_text' => ['enabled' => true, 'weight' => 40, 'queue' => 'high_risk'],
        // A price outside the category's range, which the seller confirmed (07 §5, C05).
        'price_outside_range' => ['enabled' => true, 'weight' => 30, 'queue' => 'high_risk'],
        // Many new ads from one seller in a few minutes (05 §E).
        'burst' => ['enabled' => true, 'weight' => 40, 'queue' => 'high_risk'],
        // Another ad of the seller removed by staff not long ago (MODERATION.md §3).
        'earlier_removal' => ['enabled' => true, 'weight' => 50, 'queue' => 'high_risk'],
        // A new account, or a first ad, in a category where scams concentrate (05 §E).
        'new_seller' => ['enabled' => true, 'weight' => 20, 'queue' => 'new_seller'],
        // A photo of the ad is also on an ad of another account (K-7-07; 05: re-used scam photos).
        'photo_reused' => ['enabled' => true, 'weight' => 40, 'queue' => 'high_risk'],
    ],

    // How many new ads, within how many minutes, make a burst.
    'burst' => ['ads' => 5, 'minutes' => 10],

    // An account is new for this many days. The categories are top-level keys of the catalogue,
    // with everything under them: the launch categories (D2), where the police warnings point.
    'new_seller' => [
        'account_days' => 14,
        'categories' => ['vehicles', 'property', 'mobiles', 'electronics'],
    ],

    // The photos an ad's photos are compared with: those other accounts put on ads in the last
    // `days` days, the newest `max_photos` of them (exact copies are found beyond that number too).
    // Two photos are the same up to PerceptualHash::SAME_PHOTO bits apart.
    'photo_reused' => ['days' => 365, 'max_photos' => 50_000],

    // How far back a removal of another of the seller's ads counts: the strike window (MODERATION.md §4).
    'earlier_removal' => ['days' => 180],

    /*
    |--------------------------------------------------------------------------
    | The seller risk score (K-7-10, TRS-09; 05: "a transparent points system from rules")
    |--------------------------------------------------------------------------
    |
    | Points for what Marketeka already knows about an account, added up and kept between 0 and
    | 100. Staff see the score with every line that made it, on the member's page and beside an
    | ad in review. No model, nothing hidden, nothing stored: it is worked out when asked.
    |
    | It informs a person. It never holds an ad, never changes an account and is never shown to
    | members or buyers: the ad queues above keep their own rules (BR6, BR7).
    |
    | `points` above zero raise the score, below zero lower it. A factor counted per thing
    | (strikes, reports…) gives its points for each, up to `max`; `days` is how far back it looks.
    | All starting values [A], to adjust from what moderators find in the closed beta.
    */
    'seller' => [
        // The score in words: low below `medium_from`, high from `high_from`.
        'bands' => ['medium_from' => 30, 'high_from' => 60],
        'factors' => [
            // The account was opened less than `days` days ago.
            'new_account' => ['enabled' => true, 'points' => 15, 'days' => 30],
            // None of the member's ads has been live.
            'no_ad_live_yet' => ['enabled' => true, 'points' => 10],
            // Strikes that count now (MODERATION.md §4).
            'strikes' => ['enabled' => true, 'points' => 15, 'max' => 45],
            // Suspensions, blocks on new ads and bans; one a staff member lifted does not count.
            'sanctions' => ['enabled' => true, 'points' => 20, 'max' => 40, 'days' => 365],
            'warnings' => ['enabled' => true, 'points' => 5, 'max' => 10, 'days' => 365],
            // Reports about the member that staff acted on; many reports of one ad count once.
            'reports_upheld' => ['enabled' => true, 'points' => 10, 'max' => 30, 'days' => 180],
            // The member's ads on which a risk rule above fired, "new seller" aside.
            'ads_held' => ['enabled' => true, 'points' => 5, 'max' => 15, 'days' => 30],
            // Staff checked the member's identity paper (K-5-10).
            'identity_checked' => ['enabled' => true, 'points' => -10],
            // A business staff verified from its papers (K-5-01).
            'verified_business' => ['enabled' => true, 'points' => -15],
            // A member for `days` days, with at least `ads` ads that have been live and no strikes now.
            'long_standing' => ['enabled' => true, 'points' => -10, 'days' => 365, 'ads' => 5],
        ],
    ],
];
