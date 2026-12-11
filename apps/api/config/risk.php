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
    ],

    // How many new ads, within how many minutes, make a burst.
    'burst' => ['ads' => 5, 'minutes' => 10],

    // An account is new for this many days. The categories are top-level keys of the catalogue,
    // with everything under them: the launch categories (D2), where the police warnings point.
    'new_seller' => [
        'account_days' => 14,
        'categories' => ['vehicles', 'property', 'mobiles', 'electronics'],
    ],

    // How far back a removal of another of the seller's ads counts: the strike window (MODERATION.md §4).
    'earlier_removal' => ['days' => 180],
];
