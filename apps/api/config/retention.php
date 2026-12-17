<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| How long Marketeka keeps each kind of record (K-4-19)
|--------------------------------------------------------------------------
|
| The one place the retention periods live (12 §1.10, 11 §16 point 4). The nightly
| `retention:run` applies every period below, each module through its own task, and writes a
| summary to the audit log: how many rows each rule removed or emptied, never the data. The
| privacy notice quotes these periods: change the notice when one changes.
|
| A period is "N days", "N months" or "N years". It counts back from the time the job runs, from
| the moment named beside it. The periods are the blueprint's (11, per table) and are proposals
| [R] until a lawyer confirms them.
|
| Not here, because they are not about keeping data: the hourly clean-up of photos never put on
| an ad (media.photos.abandoned_hours), dead push subscriptions, and the search queue.
*/

return [
    'periods' => [
        // Identity (11 §3)
        'otp_challenges' => '30 days',      // from when the code was sent: abuse analysis, SMS costs
        'member_sessions' => '90 days',     // from the device's last activity
        'app_tokens' => '90 days',          // from the token's last use
        'banned_numbers' => '5 years',      // a banned account's numbers, as keyed hashes, from its erasure (11 §11)
        'verification_documents' => '30 days', // a business's papers, from the decision; the outcome stays (11 §3, K-5-01)

        // Shared: members' requests about their data (K-4-18; 12 §3)
        'closed_accounts' => '30 days',     // from closing to erasure: long enough to link fraud reports
        'data_copies' => '7 days',          // a copy's file, from when it is ready
        'data_requests' => '3 years',       // the request's row, from when it was done
        'failed_jobs' => '30 days',         // queue jobs that failed, which may carry member data
        'activity_events' => '13 months',   // product analytics (08 §14, K-4-25), then only daily counts

        // Listings (11 §5)
        'drafts' => '30 days',              // an unfinished ad, from its last change
        'ended_ad_photos' => '90 days',     // photo files of a sold, expired, removed or deleted ad, from its end; fingerprints stay
        'ended_ads' => '24 months',         // then the ad is anonymised: text, contacts, private details
        'daily_stats' => '24 months',       // then rolled up to months

        // Search (11 §6)
        'favourites_of_ended_ads' => '90 days', // a saved ad that ended, from its end
        'alert_deliveries' => '90 days',
        'recently_viewed' => '90 days',     // from the last view
        'query_counts' => '13 months',
        'saved_searches' => '12 months',    // from their last use: opened, changed, or sent as an alert

        // Messaging (11 §7)
        'conversations' => '24 months',     // from the last message; a conversation under an open report is held
        'contact_reveals' => '12 months',

        // Trust (11 §8)
        'reports' => '3 years',             // from when it was made, once closed
        'moderation_decisions' => '3 years', // with their appeals and second looks
        'risk_events' => '12 months',
        'sanctions' => '5 years',           // from when they ended or were lifted
        'legal_requests' => '7 years',      // from when they were answered or refused, once no hold lasts [A: to confirm with a lawyer]

        // Notifications (11 §11)
        'notices' => '6 months',
        'outbound_messages' => '12 months',

        // AI (11 §12)
        'ai_results' => '12 months',        // each AI run and what the person did with it

        // Business (11 §9)
        'team_invitations' => '30 days',    // an invitation to a team, from when it was answered, cancelled or ran out [A]
        'import_rows' => '30 days',         // the rows of a stock file (K-5-06), from the upload
        'import_jobs' => '12 months',       // a stock file's summary, from the upload
        'leads' => '12 months',             // a business's lead (K-5-04), from its last contact or answer [A]
    ],
];
