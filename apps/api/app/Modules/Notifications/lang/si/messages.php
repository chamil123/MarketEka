<?php

declare(strict_types=1);

// Written by Claude; not yet reviewed by a native Sinhala speaker.
return [
    'otp' => 'මාකටේකා කේතය :code. කිසිවෙකුට නොදෙන්න. අපි කිසිදා නොඅසමු.',
    // A one-time code by email (K-1-12): typed on the site, never a link (BR11).
    'otp_email' => 'ඔබේ මාකටේකා කේතය :code

ඔබ එය ඉල්ලූ මාකටේකා පිටුවේ එය ඇතුළත් කරන්න. එය මිනිත්තු :minutes ක් වලංගුයි.

මෙම කේතය කිසිවෙකුට නොදෙන්න. මාකටේකා කිසි විටෙක එය දුරකථනයෙන්, චැට් මගින් හෝ ඊමේල් මගින් නොඉල්ලයි.

ඔබ කේතයක් ඉල්ලුවේ නැත්නම්, මෙම ඊමේල් පණිවිඩය නොසලකා හරින්න: එය නොමැතිව කිසිවක් වෙනස් නොවේ.

මාකටේකා',
    // The member's email address was replaced (K-1-12, 12 §1.3): to the old address.
    'email_changed' => 'ඔබේ මාකටේකා ගිණුමේ ඊමේල් ලිපිනය :email ලෙස වෙනස් කරන ලදී.

ඔබ මෙය නොකළේ නම්, ඔබේ ජංගම අංකයෙන් පුරනය වී ඔබේ ගිණුම පරීක්ෂා කරන්න, නැතහොත් මාකටේකා සහාය වෙත ලියන්න.

මාකටේකා',
    // A number was added to the account (12 §1.3): to the member's other number and email.
    'phone_added' => ':phone අංකය ඔබේ මාකටේකා ගිණුමට එක් කරන ලදී. ඔබ නොවේ නම්, ගිණුම > උපාංග තුළ අනෙක් උපාංග ඉවත් කර සහාය වෙත දන්වන්න.',
    // An email address was added to or changed on the account (12 §1.3): to the member's phone, without the address.
    'email_set' => 'ඔබේ මාකටේකා ගිණුමේ ඊමේල් ලිපිනය වෙනස් කරන ලදී. ඔබ නොවේ නම්, ගිණුම > උපාංග තුළ අනෙක් උපාංග ඉවත් කර සහාය වෙත දන්වන්න.',
    // A number left the account (security review, 9 Dec 2026): to that number, the member's other number and email.
    'phone_removed' => ':phone අංකය ඔබේ මාකටේකා ගිණුමෙන් ඉවත් කරන ලදී. ඔබ නොවේ නම්, ගිණුම > උපාංග තුළ අනෙක් උපාංග ඉවත් කර සහාය වෙත දන්වන්න.',
    // Staff released a number that is now someone else's (users.sessions_reset).
    'phone_released' => ':phone අංකය දැන් වෙනත් අයෙකු භාවිත කරන බැවින්, මාකටේකා සහාය කණ්ඩායම එය ඔබේ ගිණුමෙන් ඉවත් කළේය. ප්‍රශ්න ඇත්නම් සහාය වෙත ලියන්න.',
    // The email address was removed (K-1-12): to the member's number and the old address.
    'email_removed' => 'ඔබේ මාකටේකා ගිණුමෙන් ඊමේල් ලිපිනය ඉවත් කරන ලදී. ඔබ නොවේ නම්, ගිණුම > උපාංග තුළ අනෙක් උපාංග ඉවත් කර සහාය වෙත දන්වන්න.',
    // A sign-in from a device the member has not used before (K-1-14, 12 §1.3).
    'new_sign_in' => 'ඔබේ මාකටේකා ගිණුමට නව පිවිසීමක්: :device, :time. ඔබ නොවේ නම්, ගිණුම > උපාංග තුළ එම උපාංගය ඉවත් කරන්න.',
    'notice_email' => ':title

:text

:link

මාකටේකා',
    'sms_account_suspended' => 'මාකටේකා ගිණුම :date දක්වා අත්හිටුවා ඇත. නීතිය :code.',
    'sms_account_suspended_open' => 'මාකටේකා ගිණුම අත්හිටුවා ඇත, නීතිය :code. අපි පරීක්ෂා කරමු.',
    'sms_account_banned' => 'මාකටේකා ගිණුම වසා ඇත, නීතිය :code. සහාය අමතන්න.',
    'sms_account_restored' => 'ඔබේ මාකටේකා ගිණුම නැවත සක්‍රීය ය. පුරනය විය හැක.',
    'ops_alert' => 'මාකටේකා අනතුරු ඇඟවීම (:key), :time

:summary

එම අනතුරු ඇඟවීම මිනිත්තු :minutes ක් යන තුරු නැවත නොඑවයි; සෑම එකක්ම ලොග් එකේ ඇත.',
];
