<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Moderation after the first decision (K-2-19; MODERATION.md §2, §5; data/policy APPEALS)
|--------------------------------------------------------------------------
|
| Appeals: one per decision, decided by a different staff member. Which rules can be appealed is
| data (rule_codes.appealable, from the policy pack: all but L01 and A02).
|
| Second looks: a removal under a severe rule is checked by a second staff member, and a share of
| the ads the risk rules approve is checked after the fact.
*/

return [
    // Days after a return or removal during which the seller may appeal it (the pack says 14).
    'appeal_days' => 14,

    // Of the ads the risk rules approve (flag auto_approve), the share a person checks afterwards [A].
    'sample_percent' => 5,

    // Removals under rules of these severities wait for a second staff member to confirm them,
    // and suspend the seller's account at once until they do (MODERATION.md §4).
    'second_review_severities' => ['severe'],

    // Requests from the police, a court or another authority (K-4-20, TRS-12; MODERATION.md §6).
    // `answer_hours`: the time to act from when a request was received, by kind [A]: a takedown
    // within a day, a request to preserve within two, a request for data within a week.
    // `hold_days`: a new request holds what it names this long unless staff choose a date [A];
    // `hold_max_days`: the furthest a hold can be set at once from today (it can be extended) [A].
    'legal_requests' => [
        'answer_hours' => ['takedown' => 24, 'preservation' => 48, 'disclosure' => 168],
        'hold_days' => 180,
        'hold_max_days' => 730,
    ],

    // Members' reports (K-4-07): "something else" needs the member's own words, at least
    // `details_min` letters; any report's words are at most `details_max`.
    'reports' => [
        'details_min' => 10,
        'details_max' => 1000,
    ],

    // Strikes (MODERATION.md §4) [R]: a return or removal under a rule of these severities counts
    // for this many days, unless an appeal or a second look undid it. Reaching a number of strikes
    // blocks new ads for that many days; from `ban_review` on, the member page asks for a review
    // for a ban, which a person with users.ban decides.
    'strikes' => [
        'severities' => ['major', 'severe'],
        'days' => 180,
        'posting_blocks' => [3 => 7, 5 => 30],
        // From this many strikes, the block also takes the member's ads off the site while it lasts
        // ("5 strikes: live ads paused"). They are held, not changed, and come back when it ends.
        'pause_ads_at' => 5,
        'ban_review' => 6,
    ],
];
