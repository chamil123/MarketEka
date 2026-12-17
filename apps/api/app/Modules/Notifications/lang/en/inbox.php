<?php

declare(strict_types=1);

// The notification centre (K-2-22; 09 §5.7: each item says what happened and what to do).
// :title is the seller's ad title as they wrote it; :code and :rule a published rule; :date a day.
return [
    'ad_live' => [
        'title' => 'Your ad is live',
        'text' => '“:title” is on Marketeka until :date.',
    ],
    'ad_returned' => [
        'title' => 'Your ad needs a change',
        'text' => '“:title” was returned under rule :code, :rule. Open it to see what to change, then send it again.',
    ],
    'ad_removed' => [
        'title' => 'Your ad was removed',
        'text' => '“:title” was removed under rule :code, :rule. Open it to see why, and what you can do.',
    ],
    'ad_reinstated' => [
        'title' => 'Your ad is back on the site',
        'text' => '“:title” is live again: a second look found the decision was wrong.',
    ],
    'ad_ending' => [
        'title' => 'Your ad ends soon',
        'text' => '“:title” ends on :date. Once it ends, you can renew it free from My ads.',
    ],
    'ad_ended' => [
        'title' => 'Your ad has ended',
        'text' => '“:title” has ended. Renew it free from My ads to put it back on the site.',
    ],
    'appeal_upheld' => [
        'title' => 'Your appeal was reviewed',
        'text' => 'The decision on “:title” stands. Open the ad to read why.',
    ],
    'account_warned' => [
        'title' => 'A warning on your account',
        'text' => 'Our team recorded a warning under rule :code, :rule. Please read the posting rules.',
    ],
    'posting_blocked' => [
        'title' => 'No new ads for now',
        'text' => 'Because of earlier decisions on your ads, you cannot post new ads until :date. Your ads on the site stay there.',
    ],
    'ads_paused' => [
        'title' => 'Your ads are off the site for now',
        'text' => 'Because of earlier decisions on your ads, your ads are off the site and you cannot post new ads until :date. They come back by themselves then.',
    ],
    'ads_back' => [
        'title' => 'Your ads are back on the site',
        'text' => 'The block on your ads has ended. Your ads are on the site again, and you can post new ads.',
    ],
    'account_suspended' => [
        'title' => 'Your account is suspended',
        'text' => 'Your account is suspended until :date under rule :code, :rule. Your ads are off the site until then.',
        'text_open' => 'Your account is suspended under rule :code, :rule, while our team looks at it. Your ads are off the site meanwhile.',
    ],
    'account_banned' => [
        'title' => 'Your account is closed',
        'text' => 'Your account was closed under rule :code, :rule. Please contact support if you think this is a mistake.',
    ],
    'account_restored' => [
        'title' => 'Your account is active again',
        'text' => 'You can sign in and post again, and your ads are back on the site.',
    ],
    'message_received' => [
        'title' => 'New message from :name',
        'text' => 'About “:title”. Open the conversation in Marketeka to read it and reply.',
    ],
    // A business's lead inbox (K-5-04): :name is the buyer's, :title the ad's, :count minutes.
    'lead_unanswered' => [
        'title' => 'A buyer is waiting for your answer',
        'text' => 'The message from :name about “:title” has had no answer for more than :count minutes. Open the conversation in Marketeka to answer for your business.',
    ],
    // Reports (K-4-08): the acknowledgement, and what came of it, without saying what was done.
    'report_received' => [
        'title' => 'We received your report',
        'text' => 'Thank you. Our team will look at it and tell you here what they found. We never tell anyone who reported them. Reference: :reference.',
    ],
    'report_actioned' => [
        'title' => 'We acted on your report',
        'text' => 'Thank you. We looked into what you reported and took action under our rules. To protect everyone\'s privacy, we do not say what we did. Reference: :reference.',
    ],
    'report_dismissed' => [
        'title' => 'We looked into your report',
        'text' => 'We did not find that it broke our rules. If something new happens, please report it again. If you are in danger, call the police on 119. Reference: :reference.',
    ],
    // A review of the member's ad (K-5-09): :title the ad, :count the rating.
    'review_received' => [
        'title' => 'A new review of your ad',
        'text' => 'A buyer gave “:title” :count out of 5. You can read it and answer in Marketeka.',
    ],
    // A saved search's daily digest (K-4-12): :title is the search in words, :count the new ads.
    'search_alert' => [
        'title' => 'New ads for your saved search',
        'text' => '{1} One new ad for :title since your last alert.|[2,*] :count new ads for :title since your last alert.',
    ],
    // A saved ad's lower price (K-5-16): :title the ad, :was the price the member knew, :amount the price now.
    'price_dropped' => [
        'title' => 'A saved ad costs less now',
        'text' => 'The price of “:title” went down from :was to :amount.',
    ],
    // The copy of their data a member asked for (K-4-18): :date is the last day to download it.
    'data_export_ready' => [
        'title' => 'Your copy of your data is ready',
        'text' => 'The copy of your data you asked for is ready. Download it from Account → Your data by :date.',
    ],
    // A business's verification (K-5-01): :title is the business's name.
    'business_verified' => [
        'title' => 'Your business is verified',
        'text' => ':title now shows the "Verified business" badge on your ads, your profile and your chats.',
    ],
    'business_not_verified' => [
        'title' => 'We could not verify your business',
        'text' => 'We could not verify :title from the papers you sent. See why in Account → Business, and send new papers.',
    ],
    'business_withdrawn' => [
        'title' => 'Your "Verified business" badge was withdrawn',
        'text' => 'The badge of :title was withdrawn after a check. To ask why, contact Marketeka support.',
    ],
    // A member's identity check (K-5-10).
    'identity_checked' => [
        'title' => 'Your identity is checked',
        'text' => 'Your ads, your profile and your chats now say "ID checked".',
    ],
    'identity_not_checked' => [
        'title' => 'We could not check your identity',
        'text' => 'We could not check your identity from the photo you sent. See why in Account → Identity check, and send a new photo.',
    ],
    'identity_withdrawn' => [
        'title' => 'Your "ID checked" mark was withdrawn',
        'text' => 'The mark was withdrawn after a check. To ask why, contact Marketeka support.',
    ],
    // A business's plan (K-6-09): :title is the plan's name ("Business Pro"), :date its last day.
    'business_plan_offer' => [
        'title' => 'Launch offer: :title free',
        'text' => ':title is free for your business until :date, as a launch offer. Nothing is charged, and it does not renew by itself.',
    ],
    'business_plan_booked' => [
        'title' => 'Your business plan is ready',
        'text' => ':title is booked for your business until :date. It does not renew by itself.',
    ],
    'business_plan_ending' => [
        'title' => 'Your business plan ends soon',
        'text' => ':title ends on :date and does not renew by itself. After that your business has Business Free. See Account → Business.',
    ],
    // A business's team (K-5-02): :title is the business's name, :role a role, :name the member's.
    'team_invited' => [
        'title' => 'You are invited to a business\'s team',
        'text' => ':title invites you to its team as :role. Accept or decline it in your account. While you work for it, your ads show its "Verified business" badge.',
    ],
    'team_joined' => [
        'title' => ':name joined your team',
        'text' => ':name accepted your invitation and works for :title as :role.',
    ],
    'team_left' => [
        'title' => ':name left your team',
        'text' => ':name no longer works for :title. Their ads stay theirs, without your badge.',
    ],
    'team_removed' => [
        'title' => 'You are no longer in a business\'s team',
        'text' => 'You no longer work for :title. Your ads stay yours, without its "Verified business" badge.',
    ],
    'team_role_changed' => [
        'title' => 'Your role in a business\'s team changed',
        'text' => 'You are now :role in the team of :title.',
    ],
    // Free boosts (K-6-10): :count of them, usable until :date.
    'credits_given' => [
        'title' => 'Free boosts for your ads',
        'text' => 'You have :count free boosts to use by :date. Open one of your ads and choose Boost to use one.',
    ],
    // The fair-delivery rule (K-6-08): :title is the ad's; :date when the boost now ends; :amount given back.
    'boost_rerun' => [
        'title' => 'Your boost got its time back',
        'text' => 'The boost on ":title" could not run for a while, so it got that time back. It now runs until :date.',
    ],
    'boost_refunded' => [
        'title' => 'We gave back a boost',
        'text' => 'The boost on ":title" could not run as you bought it, so we gave back :amount to the card you paid with. Your bank may take a few days to show it.',
        'text_credit' => 'The boost on ":title" could not run, so you have your free boost back to use on an ad.',
    ],
    // Plan names for the plan notices (K-6-09): :title when the notice names a plan.
    'plans' => ['free' => 'Business Free', 'plus' => 'Business Plus', 'pro' => 'Business Pro'],
    // Roles in a business's team (K-5-02), for :role.
    'roles' => ['owner' => 'owner', 'manager' => 'a manager', 'agent' => 'an agent'],
    // The sender, when they have not given a name.
    'someone' => 'a Marketeka member',
];
