<?php

declare(strict_types=1);

// A member's own data (K-4-18): API errors, and the note inside their copy (README.txt).
return [
    'data_request_open' => 'We are already preparing a copy of your data. We will tell you when it is ready.',
    'account_closing' => 'This account is already closed.',
    'export_not_ready' => 'Your copy is still being prepared. We will tell you when it is ready.',
    'export_expired' => 'This copy is no longer available. Please ask for a new one.',

    'readme' => [
        'This is a copy of the data Marketeka keeps about you, prepared because you asked for it.',
        'marketeka-data.json holds it in sections: your account, phone numbers, agreements, signed-in devices, ads, saved ads and searches, recently viewed ads, conversations, reports, notices and your choices. Times are in UTC. Prices are in whole rupees.',
        'The csv folder holds the same data as spreadsheets, one file for each section, which Excel or Google Sheets can open.',
        'Photos are not in this file. You can see them on your ads while the ads are on the site.',
        'Keep this file safe: it holds your phone numbers and your messages. Marketeka will never ask you to send it to anyone.',
        'To ask about your data or to correct it, contact Marketeka support from the Help page on the website.',
    ],
];
