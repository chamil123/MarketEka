<?php

declare(strict_types=1);

// A business's stock file (K-5-06): the names of its fixed columns, and what is wrong with a place.
return [
    'columns' => [
        'title' => 'මාතෘකාව',
        'description' => 'විස්තරය',
        'price' => 'මිල',
        'price_confirmed' => 'අසාමාන්‍ය මිල නිවැරදියි',
        'negotiable' => 'මිල සාකච්ඡා කළ හැක',
        'district' => 'දිස්ත්‍රික්කය',
        'city' => 'නගරය',
    ],
    'district_unknown' => 'කොළඹ වැනි, Marketeka හි ඇති ආකාරයට දිස්ත්‍රික්කයක නම ලියන්න.',
    'city_unknown' => 'Marketeka හි ඇති ආකාරයට :district දිස්ත්‍රික්කයේ නගරයක නම ලියන්න.',
];
