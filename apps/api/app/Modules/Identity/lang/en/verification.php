<?php

declare(strict_types=1);

// A business's verification (K-5-01): the papers accepted, and why staff may not verify one.
return [
    'documents' => [
        'business_registration' => 'Business registration certificate',
        'incorporation' => 'Certificate of incorporation (company)',
        'trade_licence' => 'Trade licence from the local council',
        // A member's own identity (K-5-10).
        'national_id' => 'National identity card (NIC)',
        'passport' => 'Passport',
        'driving_licence' => 'Driving licence',
    ],
    'reasons' => [
        'unreadable' => [
            'label' => 'We could not read the photo',
            'help' => 'Take the photo again in good light, with the whole paper in the frame and the words sharp.',
        ],
        'mismatch' => [
            'label' => 'The name or number does not match',
            'help' => 'Give the business name and registration number exactly as the paper shows them.',
            'help_identity' => 'Give your name and the number exactly as your identity card, passport or licence shows them.',
        ],
        'not_accepted' => [
            'label' => 'We cannot accept this paper',
            'help' => 'Send a business registration certificate, a certificate of incorporation or a trade licence.',
            'help_identity' => 'Send your national identity card, your passport or your driving licence.',
        ],
        'expired' => [
            'label' => 'The paper has expired',
            'help' => 'Send the current certificate or licence.',
            'help_identity' => 'Send an identity card, passport or licence that has not expired.',
        ],
        'incomplete' => [
            'label' => 'Part of the paper is missing',
            'help' => 'Send every page or side, with nothing covered or cut off.',
        ],
    ],
];
