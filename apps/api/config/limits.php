<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Rate limits (12-security-performance-and-seo.md §1.5)
|--------------------------------------------------------------------------
|
| Each named limit is a list of rules, and every rule applies: at most `max` attempts per `per`
| seconds, counted by `by`:
|
|   ip       the client's address
|   user     the signed-in member or staff member (the address for guests)
|   subject  what the code passes: an email, a phone number, a staff id
|
| or a list of them, counted together (["subject", "ip"]: per account and address). The values are
| starting values [R]: change them here, never in code. They are enforced in the cache store
| (Valkey in production, config cache.limiter) and refused with a clear message (lang/{en,si,ta}/limits.php).
|
| Routes use them as middleware (`throttle:form_check`); code uses App\Shared\Limits\Limits.
*/

return [

    'limits' => [
        // Every /api/v1 request, per address: a ceiling against floods, far above normal use.
        'api' => [['max' => 300, 'per' => 60, 'by' => 'ip']],

        // Checking a posting form while the seller types.
        'form_check' => [['max' => 120, 'per' => 60, 'by' => 'ip']],

        // Searches: generous, but deep paging and scraping hit the daily rule (K-3).
        'search' => [['max' => 120, 'per' => 60, 'by' => 'ip'], ['max' => 3000, 'per' => 86_400, 'by' => 'ip']],

        // Suggestions while typing in the search box (K-3-09): a request every few letters.
        'search_suggest' => [['max' => 300, 'per' => 60, 'by' => 'ip']],

        // Showing a seller's phone number (FR-M2): guests after a bot check, members per day.
        'phone_reveal_guest' => [['max' => 5, 'per' => 3600, 'by' => 'ip']],
        'phone_reveal' => [['max' => 30, 'per' => 86_400, 'by' => 'user']],

        // Messages in conversations already started (K-4-01): a fast typist, not a sender of spam.
        'chat_messages' => [['max' => 60, 'per' => 60, 'by' => 'user'], ['max' => 1000, 'per' => 86_400, 'by' => 'user']],

        // Photos in chat (K-5-12) [A]: far fewer than messages; each is decoded and stored.
        'chat_images' => [['max' => 20, 'per' => 3600, 'by' => 'user'], ['max' => 60, 'per' => 86_400, 'by' => 'user']],
        // Offers in chat (K-5-13) [A]: bargaining takes a few, not dozens.
        'chat_offers' => [['max' => 10, 'per' => 3600, 'by' => 'user'], ['max' => 30, 'per' => 86_400, 'by' => 'user']],
        // New conversations (K-4-07): an account younger than chat.new_member_days starts fewer, and
        // not all at once (12 §1.5: 20 a day for new accounts); older accounts more [A].
        'first_messages_new' => [['max' => 10, 'per' => 3600, 'by' => 'user'], ['max' => 20, 'per' => 86_400, 'by' => 'user']],
        'first_messages' => [['max' => 50, 'per' => 86_400, 'by' => 'user']],

        // New accounts: ads posted (per day).
        'ad_posting' => [['max' => 5, 'per' => 86_400, 'by' => 'user']],
        // A business's people (traders) post their stock, from a file too (K-5-06, K-5-07) [A].
        'ad_posting_trader' => [['max' => 100, 'per' => 86_400, 'by' => 'user']],
        // Drafts started in the posting wizard (K-2-02); finishing one is ad_posting.
        'posting_drafts' => [['max' => 30, 'per' => 86_400, 'by' => 'user']],
        // A draft's typing saved as the seller types (K-2-09): a save after each pause, so a few a minute [A].
        'posting_autosave' => [['max' => 30, 'per' => 60, 'by' => 'user'], ['max' => 600, 'per' => 3_600, 'by' => 'user']],
        // Asking for a draft's suggestions from photos (D29): the details step asks every 5 seconds while they are read [A].
        'posting_suggestions' => [['max' => 30, 'per' => 60, 'by' => 'user']],
        // Photos added to drafts (K-2-03): an ad has at most 10, and a retry on a weak signal asks again.
        'photo_uploads' => [['max' => 60, 'per' => 600, 'by' => 'user'], ['max' => 400, 'per' => 86_400, 'by' => 'user']],
        // Reports sent (K-4-07): a report sent again about the same thing does not count.
        'reports' => [['max' => 20, 'per' => 86_400, 'by' => 'user']],
        // Saving and removing saved ads (K-4-11): generous for a person, not for a script [A].
        'favourites' => [['max' => 120, 'per' => 3_600, 'by' => 'user']],
        // Saving, changing and removing saved searches (K-4-12) [A].
        'saved_searches' => [['max' => 60, 'per' => 3_600, 'by' => 'user']],
        // Turning alerts on this device on and off (K-4-13) [A].
        'push_devices' => [['max' => 30, 'per' => 3_600, 'by' => 'user']],
        // Asking for a copy of one's data (K-4-18): only one is prepared at a time anyway [A].
        'data_export' => [['max' => 3, 'per' => 86_400, 'by' => 'user']],
        // Product analytics (K-4-25): a few batches a page, by address, as nobody is signed in to them [A].
        'events' => [['max' => 120, 'per' => 60, 'by' => 'ip']],
        // Reports of ad pages shown, for the sellers' figures (K-4-16): one an ad page opened [A].
        'ad_views' => [['max' => 600, 'per' => 3_600, 'by' => 'ip']],
        // Recording and clearing recently viewed ads (K-4-15): each ad page a member opens [A].
        'recently_viewed' => [['max' => 300, 'per' => 3_600, 'by' => 'user']],
        // Changing notification settings (K-4-14), one switch at a time [A].
        'notification_settings' => [['max' => 120, 'per' => 3_600, 'by' => 'user']],
        // Profile changes (K-1-13): a name that keeps changing is a scam pattern.
        'profile_update' => [['max' => 20, 'per' => 86_400, 'by' => 'user']],
        // Applying as a business with papers (K-5-01): each try uploads photos for staff to check [A].
        'business_apply' => [['max' => 5, 'per' => 86_400, 'by' => 'user']],
        // Sending an identity paper to be checked (K-5-10): each try uploads photos for staff [A].
        'identity_apply' => [['max' => 5, 'per' => 86_400, 'by' => 'user']],
        // A shop page (K-5-03): saving its details and logo, and opening its WhatsApp chat [A].
        'shop_update' => [['max' => 30, 'per' => 3600, 'by' => 'user']],
        'shop_contact' => [['max' => 20, 'per' => 3600, 'by' => 'ip']],
        // Inviting people to a business's team by their number (K-5-02): a member may be told of
        // each, so an owner cannot use it to reach many numbers [A].
        'team_invite' => [['max' => 20, 'per' => 86_400, 'by' => 'user']],
        // A team's changes to many of its business's ads at once (K-5-05): each names up to
        // `members.ads.bulk_max` ads [A].
        'business_ads' => [['max' => 120, 'per' => 3600, 'by' => 'user']],
        // Stock files (K-5-06): uploading one and making its drafts; each holds up to
        // `members.imports.max_rows` rows [A].
        'business_import' => [['max' => 20, 'per' => 3600, 'by' => 'user']],

        // Reviews (K-5-09) [A]: written, answered by the seller, and reported, per member.
        'review_write' => [['max' => 10, 'per' => 86_400, 'by' => 'user']],
        'review_reply' => [['max' => 30, 'per' => 3600, 'by' => 'user']],
        'review_report' => [['max' => 20, 'per' => 86_400, 'by' => 'user']],

        // Paying (K-6-03, K-6-07, K-6-10): orders and gateway pages a member asks for, promo codes a
        // member tries (so codes cannot be guessed), and callbacks from the gateway's servers.
        'checkout' => [['max' => 30, 'per' => 3600, 'by' => 'user']],
        'promo_check' => [['max' => 20, 'per' => 3600, 'by' => 'user']],
        'gateway_notify' => [['max' => 300, 'per' => 60, 'by' => 'ip']],
        // Invoice PDF files (K-6-05): each is drawn when asked for, so a member cannot make many [A].
        'invoice_pdf' => [['max' => 30, 'per' => 3600, 'by' => 'user']],

        // One-time codes (12 §1.3): per number an hour and a day, per address a day. The wait between
        // codes (30 s, 60 s, 5 min) is Identity's PhoneCodes::RESEND_AFTER.
        'otp_send' => [['max' => 5, 'per' => 3600, 'by' => 'subject'], ['max' => 10, 'per' => 86_400, 'by' => 'subject'], ['max' => 30, 'per' => 86_400, 'by' => 'ip']],
        // Three wrong codes, then a 10-minute wait (09 §6).
        'otp_verify' => [['max' => 3, 'per' => 600, 'by' => 'subject']],
        // Signing in with Google (K-1-12): starts and finishes, per address [A].
        'google_sign_in' => [['max' => 20, 'per' => 3600, 'by' => 'ip']],

        // Staff sign-in: per account and address, with an hourly ceiling per address (back-off).
        // Also per account from any address (12 §1.5: password spraying from many addresses) [A].
        'staff_sign_in' => [['max' => 5, 'per' => 60, 'by' => ['subject', 'ip']], ['max' => 30, 'per' => 3600, 'by' => 'ip'], ['max' => 20, 'per' => 3600, 'by' => 'subject']],
        // The authenticator code, per account: a known password must not allow thousands of
        // guesses a day (security review, 9 Dec 2026) [A]. Successes count too, then clear.
        'staff_code' => [['max' => 5, 'per' => 60, 'by' => 'subject'], ['max' => 10, 'per' => 3600, 'by' => 'subject'], ['max' => 20, 'per' => 86_400, 'by' => 'subject']],
    ],

    /*
    | The website's own server. Its shared, cached reads (search, ads, categories, the site notice)
    | come from one address for every visitor, so per-address limits would soon refuse the whole site
    | (found while preparing the load test, 9 Dec 2026). It sends this key as X-Site-Key, from its
    | server only, never to a browser; with it, the throttle middleware lets the call through. Calls
    | for one visitor (sign-in, showing a number, posting) go without it, with the visitor's address.
    | At least 32 characters (`php -r "echo bin2hex(random_bytes(32));"`); empty: no call is exempt.
    */
    'website_key' => env('LIMITS_WEBSITE_KEY'),

];
