<?php

declare(strict_types=1);

// The figures for the transparency note (K-5-19, TRS-13), as the back office shows them.
return [
    'title' => 'Transparency figures',
    'intro' => 'What moderation did in a year, as counts, for the public transparency note. No member, ad or staff member is named here, so the figures can be copied into the note as they are. A person writes the note.',
    'year' => 'Year :year',
    'range' => 'From :from to :to.',
    'partial' => 'This year is not over: the figures still grow. Publish a note only for a finished year.',
    'none' => 'Nothing to count in this year yet.',
    'rules_title' => 'Returns and removals by rule',
    'rules_intro' => 'Every return and removal names a rule. The titles are the ones on the public rules page.',
    'rules_none' => 'No ad was returned or removed in this year.',
    'columns' => [
        'rule' => 'Rule',
        'returned' => 'Returned to fix',
        'removed' => 'Removed',
        'figure' => 'Figure',
        'count' => 'Count',
    ],
    'no_share' => 'nothing to divide',
    'sections' => [
        'ads' => 'Ads',
        'decisions' => 'Review by staff',
        'appeals' => 'Appeals',
        'reports' => 'Reports from members',
        'accounts' => 'Account measures',
        'legal' => 'Requests from authorities',
        'reviews' => 'Reviews of sellers',
    ],
    'rows' => [
        'ads' => [
            'submitted' => 'Ads sent in for review',
            'published' => 'Ads published',
        ],
        'decisions' => [
            'reviewed' => 'Ads a person reviewed',
            'approved' => 'Approved',
            'returned' => 'Returned to the seller to fix',
            'removed' => 'Removed',
            'by_rules' => 'Published by the risk rules without a person',
        ],
        'appeals' => [
            'opened' => 'Appeals received',
            'decided' => 'Appeals decided',
            'upheld' => 'Decision kept',
            'overturned' => 'Decision changed',
            'overturned_share' => 'Share of decided appeals that changed the decision',
        ],
        'reports' => [
            'received' => 'Reports received',
            'actioned' => 'Reports acted on',
            'dismissed' => 'Reports closed without action',
        ],
        'accounts' => [
            'warning' => 'Warnings',
            'posting_block' => 'Blocks on new ads',
            'suspension' => 'Suspensions',
            'ban' => 'Bans',
            'lifted' => 'Measures lifted',
        ],
        'legal' => [
            'disclosure' => 'Requests for information',
            'takedown' => 'Requests to take content down',
            'preservation' => 'Requests to keep records',
            'total' => 'All requests',
        ],
        'reviews' => [
            'hidden' => 'Reviews hidden under a review rule',
        ],
    ],
];
