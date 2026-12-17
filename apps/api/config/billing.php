<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Billing: what Marketeka sells, and how (R2; 13 §4, PAY-02, PAY-04)
|--------------------------------------------------------------------------
|
| products  Each product needs code to deliver it, so the list is here. `php artisan
|           billing:products` writes it to the `products` table of the default market (idempotent;
|           a product that leaves this list is retired, never deleted, since orders point at it).
|           Names and descriptions: Billing's lang/{en,si,ta}/products.php. Prices are not here:
|           staff schedule them in the back office, published `catalogue.price_notice_days`
|           before they apply (BR9).
| plans     Business plans and their limits (13 §4.2). Written to `plans` when a plan is first
|           created; after that the table is the source (staff tune limits without a release).
| slots     How many ads may hold a placement at once: Top per category and district (BR8: at
|           most two above the results), Featured per category [A].
| gateway   The payment gateway for paid orders (K-6-03): "payhere", with `payhere` filled in.
|           Until one is set, only orders that cost nothing (a staff grant, an offer, a free boost)
|           can complete.
| pending_minutes  An order left unpaid this long is cancelled (`billing:expire-orders`), giving
|           back its promo code's use; a payment the gateway confirms later still delivers it [A].
| buyer_email  Sent to the gateway's page for a member without a verified email (PayHere needs
|           one): Marketeka's own billing address [A].
| payhere   PayHere's merchant id and secret (checkout and callbacks), and the merchant API's app
|           id and secret (reconciliation and refunds; the server's address must be on PayHere's
|           list). `sandbox` until the owner goes live. `notify_url`: the public address PayHere
|           posts to, when it is not this API's own (PayHere cannot reach localhost).
| reconcile The daily check against the gateway (K-6-04): orders of the last `days` days, at most
|           `max_orders`, with a pause between calls (PayHere answers 20 calls in 10 seconds).
| invoices  Invoice and credit note numbers (K-6-05) and the seller printed on them [A].
| tax       Tax lines on invoices: off until Q26 (VAT registration) is answered.
| launch_offer  D11 (K-6-09): the first `businesses` verified businesses get `product` (a plan)
|           free when they are verified, once each, while the `launch_offer` flag is on. Its
|           end date is fixed when it is given, so the later price is never a surprise.
| plan_reminder_days  A business is told this many days before its plan ends, once each (MR3:
|           nothing renews by itself) [A].
| launch_credits  K-6-10: free boosts (`credits`: product code => how many) for the first
|           `members` members whose ad goes live, usable for `days`, once each, while the
|           `launch_credits` flag is on [A]. Bumps and Urgent only: Top and Featured have few slots.
| credits   The most staff give a member at once, and for how long (K-6-10) [A].
| bank_transfer  K-6-13: Marketeka's own bank account, shown to a member who pays a plan by bank
|           transfer (the `bank_transfer` flag). Until all four are filled in, the choice is not
|           offered. `days`: how long such an order waits for the money before it is cancelled;
|           `confirm_days`: the working days the member is told a check takes [A].
|
| Money is in minor units (cents) of the market's currency; prices are whole rupees.
*/

return [
    'products' => [
        'bump' => ['kind' => 'boost', 'placement' => 'bump', 'days' => null],
        'top_7d' => ['kind' => 'boost', 'placement' => 'top', 'days' => 7],
        'urgent_7d' => ['kind' => 'boost', 'placement' => 'urgent', 'days' => 7],
        'featured_7d' => ['kind' => 'boost', 'placement' => 'featured', 'days' => 7],
        'plan_plus_1m' => ['kind' => 'plan', 'plan' => 'plus', 'days' => 30],
        'plan_plus_3m' => ['kind' => 'plan', 'plan' => 'plus', 'days' => 90],
        'plan_plus_12m' => ['kind' => 'plan', 'plan' => 'plus', 'days' => 365],
        'plan_pro_1m' => ['kind' => 'plan', 'plan' => 'pro', 'days' => 30],
        'plan_pro_3m' => ['kind' => 'plan', 'plan' => 'pro', 'days' => 90],
        'plan_pro_12m' => ['kind' => 'plan', 'plan' => 'pro', 'days' => 365],
    ],

    // 13 §4.2, as proposed [A]: tune after three months of real use (13 §8.5).
    'plans' => [
        'free' => ['live_ads' => 10, 'team_members' => 1, 'bumps_per_month' => 0, 'top_ads_per_month' => 0, 'full_statistics' => false, 'scheduled_bumps' => false],
        'plus' => ['live_ads' => 50, 'team_members' => 2, 'bumps_per_month' => 10, 'top_ads_per_month' => 0, 'full_statistics' => false, 'scheduled_bumps' => false],
        'pro' => ['live_ads' => 200, 'team_members' => 6, 'bumps_per_month' => 10, 'top_ads_per_month' => 2, 'full_statistics' => true, 'scheduled_bumps' => true],
    ],

    'slots' => [
        'top' => 2,
        'featured' => 4,
    ],

    'launch_offer' => [
        'businesses' => 300,
        'product' => 'plan_pro_12m',
    ],

    'plan_reminder_days' => [14, 3],

    'launch_credits' => [
        'members' => 5000,
        'credits' => ['bump' => 2, 'urgent_7d' => 1],
        'days' => 90,
    ],

    'credits' => [
        'max_units' => 10,
        'max_days' => 365,
    ],

    'gateway' => env('BILLING_GATEWAY'),

    'bank_transfer' => [
        'bank' => env('BANK_TRANSFER_BANK'),
        'branch' => env('BANK_TRANSFER_BRANCH'),
        'account_name' => env('BANK_TRANSFER_ACCOUNT_NAME'),
        'account_number' => env('BANK_TRANSFER_ACCOUNT_NUMBER'),
        'days' => 7,
        'confirm_days' => 2,
    ],
    'pending_minutes' => 120,
    // What a boost did (K-5-08) [A]: the `shown` latest boosts of an ad, and the days a bump is
    // measured over (the day it ran, then the days after).
    'results' => ['shown' => 10, 'bump_days' => 3],
    'buyer_email' => env('BILLING_BUYER_EMAIL'),

    'payhere' => [
        'merchant_id' => env('PAYHERE_MERCHANT_ID'),
        'merchant_secret' => env('PAYHERE_MERCHANT_SECRET'),
        'app_id' => env('PAYHERE_APP_ID'),
        'app_secret' => env('PAYHERE_APP_SECRET'),
        'sandbox' => (bool) env('PAYHERE_SANDBOX', true),
        'notify_url' => env('PAYHERE_NOTIFY_URL'),
    ],

    'reconcile' => [
        'days' => 3,
        'max_orders' => 2000,
        'pause_ms' => 600,
    ],

    // The revenue screen (K-6-12): how many months it lists, the current one first.
    'revenue' => ['months' => 12],

    // The fair-delivery rule (K-6-08; 13 §4.1) [A]: a boost whose ad is off the site waits up to
    // `wait_days`, then what it did not run is given back; an outage staff record gives the boosts
    // running then their time again when it lasted at least `outage_minutes`; outages older than
    // `outage_max_age_days` can no longer be recorded.
    'fair_delivery' => [
        'wait_days' => 30,
        'outage_minutes' => 60,
        'outage_max_age_days' => 30,
    ],

    'invoices' => [
        'prefix' => 'INV',
        'credit_note_prefix' => 'CN',
        'seller' => [
            'name' => env('BILLING_SELLER_NAME', 'Marketeka'),
            'address' => env('BILLING_SELLER_ADDRESS'),
            'tax_no' => env('BILLING_SELLER_TAX_NO'),
        ],
    ],

    'tax' => [
        'enabled' => false,
        'name' => 'VAT',
        'rate_percent' => 0,
    ],
];
