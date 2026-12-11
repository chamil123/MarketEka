<?php

declare(strict_types=1);

// Members' reports (K-4-07): the reasons a member chooses from (Trust's ReportReason).
return [
    'reasons' => [
        'advance_payment' => 'Asked me to pay before I saw the item',
        'fake_payment' => 'Sent a fake or doubtful payment proof',
        'code_request' => 'Asked for a code or a password',
        'impersonation' => 'Pretends to be someone else, or Marketeka',
        'scam' => 'Another scam',
        'harassment' => 'Abuse, threats or harassment',
        'spam' => 'Spam or unwanted messages',
        'other' => 'Something else',
    ],
    // Reporting an ad (K-4-08): the same reasons read for an ad, and its own.
    'ad_reasons' => [
        'advance_payment' => 'Asks for payment before the item can be seen',
        'scam' => 'Looks like a scam',
        'prohibited' => 'Sells something not allowed (weapons, drugs, wild animals…)',
        'stolen_or_fake' => 'Stolen or fake goods',
        'impersonation' => 'Pretends to be another business, or Marketeka',
        'wrong_details' => 'Wrong price, photos, details or category',
        'duplicate' => 'Posted again and again, or not a real ad',
        'offensive' => 'Offensive or sexual content',
        'other' => 'Something else',
    ],
    // Reporting a member from their profile (K-2-13).
    'member_reasons' => [
        'scam' => 'Scams people, or tried to scam me',
        'impersonation' => 'Pretends to be someone else, a business, or Marketeka',
        'harassment' => 'Abuse, threats or harassment',
        'spam' => 'Sends spam or unwanted messages',
        'other' => 'Something else',
    ],
];
