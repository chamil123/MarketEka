<?php

declare(strict_types=1);

// A business's stock file (K-5-06): the names of its fixed columns, and what is wrong with a place.
return [
    'columns' => [
        'title' => 'தலைப்பு',
        'description' => 'விவரம்',
        'price' => 'விலை',
        'price_confirmed' => 'வழக்கத்துக்கு மாறான விலை சரியானது',
        'negotiable' => 'விலை பேசலாம்',
        'district' => 'மாவட்டம்',
        'city' => 'நகரம்',
    ],
    'district_unknown' => 'கொழும்பு போன்று, Marketeka இல் உள்ளபடி ஒரு மாவட்டத்தின் பெயரை எழுதவும்.',
    'city_unknown' => 'Marketeka இல் உள்ளபடி :district மாவட்டத்தின் ஒரு நகரத்தின் பெயரை எழுதவும்.',
];
