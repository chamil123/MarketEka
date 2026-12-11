<?php

declare(strict_types=1);

// ஒவ்வொரு தேடலுக்கும் உள்ள வடிகட்டிகளின் பெயர்கள் (K-3-06).
return [
    'ad_type' => 'விளம்பர வகை',
    'price' => 'விலை',
    'seller_kind' => 'விற்பனையாளர்',
    // A paid label (K-6-06): only ads that have it.
    'urgent' => 'அவசரம்',
    'ad_types' => [
        'sell' => 'விற்பனைக்கு',
        'rent' => 'வாடகைக்கு',
        'wanted' => 'தேவை',
        'service' => 'சேவைகள்',
        'job' => 'வேலைகள்',
    ],
    'seller_kinds' => [
        'private' => 'தனிநபர் விற்பனையாளர்',
        'trader' => 'வணிகம்',
    ],
];
