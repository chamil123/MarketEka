<?php

declare(strict_types=1);

// What each retention period covers (K-4-19), as the back office's Retention page shows it.
// The periods themselves are in config/retention.php.
return [
    'rules' => [
        'otp_challenges' => 'Sign-in codes, from when they were sent',
        'member_sessions' => 'Signed-in devices, from their last activity',
        'app_tokens' => 'App sign-ins, from their last use',
        'banned_numbers' => 'A banned account\'s numbers, as keyed hashes, from its erasure',
        'verification_documents' => 'A business\'s papers sent for verification, from the decision (the outcome stays)',
        'closed_accounts' => 'Closed accounts, from closing to erasure',
        'data_copies' => 'A copy of a member\'s data, from when it is ready',
        'data_requests' => 'Members\' requests about their data, from when they were done',
        'failed_jobs' => 'Background jobs that failed',
        'activity_events' => 'Product analytics events, then only daily counts',
        'drafts' => 'Unfinished ads, from their last change',
        'ended_ad_photos' => 'Photo files of ended ads, from their end',
        'ended_ads' => 'Ended ads, then made anonymous',
        'daily_stats' => 'Daily figures of ads, then by month',
        'favourites_of_ended_ads' => 'Saved ads that ended, from their end',
        'alert_deliveries' => 'Saved-search alerts sent',
        'recently_viewed' => 'Recently viewed ads, from the last view',
        'query_counts' => 'Daily counts of searched words',
        'saved_searches' => 'Saved searches, from their last use (opened, changed or sent as an alert)',
        'conversations' => 'Conversations, from the last message',
        'contact_reveals' => 'Numbers shown to buyers',
        'reports' => 'Reports, once closed',
        'moderation_decisions' => 'Moderation decisions, with their appeals and second looks',
        'risk_events' => 'Risk signals at posting',
        'sanctions' => 'Sanctions, from when they ended or were lifted',
        'legal_requests' => 'Requests from authorities, once answered and not on hold',
        'notices' => 'Notices in the notification centre',
        'outbound_messages' => 'The log of messages sent (without their text)',
        'ai_results' => 'AI runs and what sellers did with their suggestions',
        'team_invitations' => 'Invitations to a business\'s team, from when they were answered, cancelled or ran out',
        'leads' => 'A business\'s leads (who got in touch about its ads), from their last contact or answer',
        'import_rows' => 'A stock file\'s rows, from the upload',
        'import_jobs' => 'A stock file\'s summary (name, counts, outcome), from the upload',
    ],
    'units' => [
        'hours' => '{1} :count hour|[2,*] :count hours',
        'days' => '{1} :count day|[2,*] :count days',
        'months' => '{1} :count month|[2,*] :count months',
        'years' => '{1} :count year|[2,*] :count years',
    ],
];
