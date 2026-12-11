<?php

declare(strict_types=1);

// What each retention period covers (K-4-19), as the back office's Retention page shows it.
// The periods themselves are in config/retention.php.
return [
    'rules' => [
        'otp_challenges' => 'පුරනය වීමේ කේත, යැවූ දින සිට',
        'member_sessions' => 'පුරනය වූ උපාංග, අවසන් ක්‍රියාකාරකමේ සිට',
        'app_tokens' => 'යෙදුම් පුරනය වීම්, අවසන් භාවිතයේ සිට',
        'banned_numbers' => 'තහනම් කළ ගිණුමක අංක, යතුරු සහිත hash ලෙස, මකා දැමීමේ සිට',
        'verification_documents' => 'තහවුරු කිරීම සඳහා එවූ ව්‍යාපාරයක ලේඛන, තීරණයේ සිට (ප්‍රතිඵලය රැඳේ)',
        'closed_accounts' => 'වසා දැමූ ගිණුම්, වසා දැමීමේ සිට මකා දැමීම දක්වා',
        'data_copies' => 'සාමාජිකයෙකුගේ දත්ත පිටපතක්, සූදානම් වූ දින සිට',
        'data_requests' => 'දත්ත පිළිබඳ සාමාජික ඉල්ලීම්, අවසන් කළ දින සිට',
        'failed_jobs' => 'අසාර්ථක වූ පසුබිම් කාර්යයන්',
        'activity_events' => 'නිෂ්පාදන විශ්ලේෂණ සිදුවීම්, පසුව දෛනික ගණන් පමණි',
        'drafts' => 'නිම නොකළ දැන්වීම්, අවසන් වෙනස්කමේ සිට',
        'ended_ad_photos' => 'අවසන් වූ දැන්වීම්වල ඡායාරූප ගොනු, අවසන් වූ දින සිට',
        'ended_ads' => 'අවසන් වූ දැන්වීම්, පසුව නිර්නාමික කෙරේ',
        'daily_stats' => 'දැන්වීම්වල දෛනික සංඛ්‍යා, පසුව මාසිකව',
        'favourites_of_ended_ads' => 'අවසන් වූ සුරැකි දැන්වීම්, අවසන් වූ දින සිට',
        'alert_deliveries' => 'යැවූ සුරැකි සෙවුම් ඇඟවීම්',
        'recently_viewed' => 'මෑතකදී බැලූ දැන්වීම්, අවසන් බැලීමේ සිට',
        'query_counts' => 'සෙවූ වචනවල දෛනික ගණන්',
        'saved_searches' => 'සුරැකි සෙවුම්, අවසන් භාවිතයේ සිට (විවෘත කිරීම, වෙනස් කිරීම හෝ ඇඟවීමක් ලෙස යැවීම)',
        'conversations' => 'සංවාද, අවසන් පණිවිඩයේ සිට',
        'contact_reveals' => 'ගැනුම්කරුවන්ට පෙන්වූ අංක',
        'reports' => 'වාර්තා, වසා දැමූ පසු',
        'moderation_decisions' => 'සමාලෝචන තීරණ, ඒවායේ අභියාචනා සහ නැවත බැලීම් සමඟ',
        'risk_events' => 'පළ කිරීමේදී අවදානම් සංඥා',
        'sanctions' => 'සම්බාධක, අවසන් වූ හෝ ඉවත් කළ දින සිට',
        'legal_requests' => 'බලධාරීන්ගේ ඉල්ලීම්, පිළිතුරු දී රඳවා නොමැති විට',
        'notices' => 'දැනුම්දීම් මධ්‍යස්ථානයේ දැනුම්දීම්',
        'outbound_messages' => 'යැවූ පණිවිඩ ලොගය (පෙළ නොමැතිව)',
    ],
    'units' => [
        'hours' => '{1} පැය :count|[2,*] පැය :count',
        'days' => '{1} දින :count|[2,*] දින :count',
        'months' => '{1} මාස :count|[2,*] මාස :count',
        'years' => '{1} වසර :count|[2,*] වසර :count',
    ],
];
