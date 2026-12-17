<?php

declare(strict_types=1);

// Reviews of sellers (K-5-09): errors, the words a reviewer may tick, why a review is held, the seller's notice.
return [
    'errors' => [
        'own_ad' => 'You cannot review your own ad.',
        'own_team' => 'You cannot review a seller in your own business team.',
        'exists' => 'You have already reviewed this ad.',
        'no_contact' => 'You can review a seller only after you were in contact about this ad: a chat they answered, or their number shown to you.',
        'too_soon' => 'You can review this seller :hours hours after your first contact. Please come back later.',
        'too_late' => 'Reviews can be written up to :days days after the contact. This one is too old.',
        'not_published' => 'Only a review that is on the site can be answered.',
        'contact_details' => 'Please leave out phone numbers, email addresses and links.',
        'tag_unknown' => 'Please choose from the words offered.',
        'decided' => 'This review has already been decided.',
        'rule' => 'Choose one of the review rules (R01 to R04).',
    ],
    'tags' => [
        'as_described' => 'As described',
        'fair_price' => 'Fair price',
        'quick_reply' => 'Quick to reply',
        'on_time' => 'On time',
        'friendly' => 'Friendly',
        'not_as_described' => 'Not as described',
        'slow_reply' => 'Slow to reply',
        'no_show' => 'Did not come',
    ],
    'holds' => [
        'new_account' => 'The writer joined recently',
        'burst' => 'The seller got many reviews in a short time',
        'same_seller' => 'The writer reviewed the same seller recently',
    ],
    'notice' => [
        'title' => 'New review of your ad',
        'body' => ':rating out of 5 for ":title".',
    ],
];
