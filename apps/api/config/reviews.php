<?php

declare(strict_types=1);

/*
 * Reviews of sellers (K-5-09, TRS-06; BR12) [A]: who may write one and when, what it may hold, and
 * the checks that hold a review for a person before it shows.
 */
return [
    // A review may be written from `wait_hours` after the contact (the seller's first reply, or
    // the number shown) until `window_days` after it.
    'wait_hours' => 24,
    'window_days' => 90,

    // An average shows once a seller has this many published reviews.
    'min_shown' => 3,

    'body_max' => 1000,
    'reply_max' => 600,
    'tags_max' => 4,
    // What a reviewer may tick: words in trust::reviews.tags.
    'tags' => ['as_described', 'fair_price', 'quick_reply', 'on_time', 'friendly', 'not_as_described', 'slow_reply', 'no_show'],

    // A review is held for a person when its writer joined less than `new_account_days` ago, when
    // the seller got `burst_count` reviews in the last `burst_hours`, or when the writer reviewed
    // the same seller in the last `same_seller_days`.
    'checks' => [
        'new_account_days' => 7,
        'burst_count' => 5,
        'burst_hours' => 24,
        'same_seller_days' => 30,
    ],

    // Reports that put a published review in the staff's queue: one is enough [A].
    'report_queue' => 1,

    'per_page' => 20,
    // Ads a member may still review, listed on their reviews page.
    'can_review_max' => 20,
];
