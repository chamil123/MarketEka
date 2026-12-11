<?php

declare(strict_types=1);

// Members' reports (K-4-07): the reasons a member chooses from (Trust's ReportReason).
return [
    'reasons' => [
        'advance_payment' => 'භාණ්ඩය දැකීමට පෙර මුදල් ගෙවන්නැයි ඉල්ලුවා',
        'fake_payment' => 'ව්‍යාජ හෝ සැක සහිත ගෙවීම් සාක්ෂියක් එව්වා',
        'code_request' => 'කේතයක් හෝ මුරපදයක් ඉල්ලුවා',
        'impersonation' => 'වෙනත් අයෙකු හෝ මාකටේකා ලෙස පෙනී සිටියි',
        'scam' => 'වෙනත් වංචාවක්',
        'harassment' => 'අපහාස, තර්ජන හෝ හිරිහැර',
        'spam' => 'ස්පෑම් හෝ අනවශ්‍ය පණිවිඩ',
        'other' => 'වෙනත් දෙයක්',
    ],
    // Reporting an ad (K-4-08): the same reasons read for an ad, and its own.
    'ad_reasons' => [
        'advance_payment' => 'භාණ්ඩය දැකීමට පෙර මුදල් ගෙවන්නැයි ඉල්ලයි',
        'scam' => 'වංචාවක් ලෙස පෙනේ',
        'prohibited' => 'තහනම් දෙයක් විකුණයි (ආයුධ, මත්ද්‍රව්‍ය, වන සතුන්…)',
        'stolen_or_fake' => 'සොරකම් කළ හෝ ව්‍යාජ භාණ්ඩ',
        'impersonation' => 'වෙනත් ව්‍යාපාරයක් හෝ මාකටේකා ලෙස පෙනී සිටියි',
        'wrong_details' => 'මිල, ඡායාරූප, විස්තර හෝ කාණ්ඩය වැරදියි',
        'duplicate' => 'නැවත නැවත පළ කර ඇත, නැතහොත් සැබෑ දැන්වීමක් නොවේ',
        'offensive' => 'අපහාසාත්මක හෝ ලිංගික අන්තර්ගතය',
        'other' => 'වෙනත් දෙයක්',
    ],
    // Reporting a member from their profile (K-2-13).
    'member_reasons' => [
        'scam' => 'මිනිසුන් වංචා කරයි, නැතහොත් මා වංචා කිරීමට උත්සාහ කළා',
        'impersonation' => 'වෙනත් අයෙකු, ව්‍යාපාරයක් හෝ මාකටේකා ලෙස පෙනී සිටියි',
        'harassment' => 'අපහාස, තර්ජන හෝ හිරිහැර',
        'spam' => 'ස්පෑම් හෝ අනවශ්‍ය පණිවිඩ එවයි',
        'other' => 'වෙනත් දෙයක්',
    ],
];
