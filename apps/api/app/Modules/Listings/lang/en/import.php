<?php

declare(strict_types=1);

// A business's stock file (K-5-06): the names of its fixed columns, and what is wrong with a place.
return [
    'columns' => [
        'title' => 'Title',
        'description' => 'Description',
        'price' => 'Price',
        'price_confirmed' => 'Unusual price is right',
        'negotiable' => 'Negotiable',
        'district' => 'District',
        'city' => 'Town',
    ],
    'district_unknown' => 'Write a district as Marketeka names it, such as Colombo.',
    'city_unknown' => 'Write a town of :district as Marketeka names it.',
];
