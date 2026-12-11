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
    // Ads the risk rules find nothing in go live without a person (K-2-17). Off at launch (D18).
    'auto_approve' => ['default' => false, 'public' => false],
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
];
