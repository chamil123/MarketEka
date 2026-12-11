<?php

declare(strict_types=1);

// Names of the filters every search has (K-3-06). A category's own filters take their names from its form.
return [
    'ad_type' => 'Kind of ad',
    'price' => 'Price',
    'seller_kind' => 'Seller',
    // A paid label (K-6-06): only ads that have it.
    'urgent' => 'Urgent',
    'ad_types' => [
        'sell' => 'For sale',
        'rent' => 'For rent',
        'wanted' => 'Wanted',
        'service' => 'Services',
        'job' => 'Jobs',
    ],
    'seller_kinds' => [
        'private' => 'Private seller',
        'trader' => 'Business',
    ],
];
