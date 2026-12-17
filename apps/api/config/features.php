<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Feature flags: runtime switches (ADM-09, 11 §13)
|--------------------------------------------------------------------------
|
| key => default and whether the website may know it (`public`: sent in GET /api/v1/meta).
| Super administrators turn them on and off in the back office, with a reason, audited. Most are
| kill switches for an emergency (12 §1.3: one per OTP channel; 10 §9: one for AI). Labels and
| help are in lang/{en,si,ta}/features.php. Code asks App\Shared\Features\Features::enabled(), or
| routes use the `feature:<key>` middleware.
*/

return [
    'posting' => ['default' => true, 'public' => true],
    'chat' => ['default' => true, 'public' => true],
    'otp_whatsapp' => ['default' => true, 'public' => false],
    'otp_sms' => ['default' => true, 'public' => false],
    // Codes by email: signing in by email (members abroad), adding an address (K-1-12). Public:
    // the website offers "Use email instead" only while it is on.
    'otp_email' => ['default' => true, 'public' => true],
    'new_device_alerts' => ['default' => true, 'public' => false],
    'google_sign_in' => ['default' => false, 'public' => true],
    'ai' => ['default' => false, 'public' => false],
    // Details suggested from a new ad's photos (D29) by our own photo reader (VISION_URL). Needs `ai`
    // too. Off until the photo reader passes its evaluation (AI-PHOTO-SUGGESTIONS.md §9).
    'ai_suggestions' => ['default' => false, 'public' => true],
    // Ads the risk rules find nothing in go live without a person (K-2-17). Off at launch (D18).
    'auto_approve' => ['default' => false, 'public' => false],
    // Photos in chat (K-5-12, MSG-06): a member may send a photo once the other side has written.
    // Off until moderators are ready to see photos in reported conversations [A]. Photos already
    // sent stay readable while it is off.
    'chat_images' => ['default' => false, 'public' => true],
    // Offers in chat (K-5-13, BUY-04): a price offered, accepted or declined, as a message. Never a
    // payment (BR14). Off until the owner has tried it [A].
    'chat_offers' => ['default' => false, 'public' => true],
    // How a seller usually answers, on ads and in chat (K-4-09, TRS-05). Collected every night from
    // the start; shown once there is enough data (05 §C: "MVP collected, R2 shown") [A].
    'reply_facts' => ['default' => false, 'public' => false],
    // Alerts on members' devices by web push (K-4-13, NTF-02); also needs the VAPID keys
    // (config/messaging.php). Off: nothing is pushed and the website offers no switch.
    'web_push' => ['default' => true, 'public' => false],
    // Apps register their devices for alerts (K-4-24): a Firebase token a device, Android or iOS.
    // Off until the apps exist (K-8-01): nothing is sent to an app yet, so nothing is kept.
    'app_push' => ['default' => false, 'public' => false],
    // Business accounts (K-5-01, BIZ-01): a member applies with their registration papers, staff
    // check them, and a "Verified business" badge shows on their ads, profile and chats. Off until
    // the business offer is launched (R2): the form is closed and no badge is shown [A].
    'business_accounts' => ['default' => false, 'public' => true],
    // A member's optional identity check (K-5-10, ACC-08): they send their identity card, passport
    // or driving licence, staff check it, and their ads, profile and chats say "ID checked". Off
    // until moderators have time for the queue and the owner has confirmed the privacy notice
    // names it [A].
    'identity_verification' => ['default' => false, 'public' => true],
    // The launch offer for businesses (K-6-09, D11): the first `billing.launch_offer.businesses`
    // verified businesses get the plan in `billing.launch_offer.product` free, from the day they
    // are verified. On: the owner decided it (D11); it does nothing while business accounts are off.
    'launch_offer' => ['default' => true, 'public' => false],
    // Plan limits on live ads (K-6-09, 13 §4.2): a verified business may have as many live ads as
    // its plan allows. Off: posting has no limit on live ads at launch (BR2); switched on only
    // with 30 days' notice (BR9) [A].
    'plan_limits' => ['default' => false, 'public' => false],
    // Promo codes at checkout (K-6-10, PAY-11): a member types a code staff published and sees what
    // it takes off before paying. Off until members can buy (K-6-07) [A].
    'promo_codes' => ['default' => false, 'public' => true],
    // The launch credits (K-6-10): free boosts (`billing.launch_credits`) for the first members
    // whose ad goes live. Off until members can use them at checkout (K-6-07) [A].
    'launch_credits' => ['default' => false, 'public' => false],
    // Members buy boosts for their own ads (K-6-07): the "Boost" button on My ads, the boost page,
    // and the order and invoice pages. Paid boosts need a gateway too (`billing.gateway`, K-6-03);
    // free boosts and fully discounted ones work without one. Off until the owner opens payments.
    'member_checkout' => ['default' => false, 'public' => true],
    // A business plan paid by bank transfer (K-6-13, PAY-03): the member sends the amount with the
    // order's reference to Marketeka's account (`billing.bank_transfer`), and an administrator
    // records it from the bank statement. Needs `member_checkout` and the account's details. Off
    // until the owner has the account and someone to read its statement [A].
    'bank_transfer' => ['default' => false, 'public' => true],
    // Reviews of sellers (K-5-09, TRS-06; BR12): writing them, the ratings on ad pages, seller
    // profiles and shop pages, and the staff's reviews queue. Off until there is enough activity
    // for reviews to mean something (17 "Gate: needs activity") and moderators to read the queue.
    'reviews' => ['default' => false, 'public' => true],
];
