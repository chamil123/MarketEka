<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Message channels (K-1-24, 10 §12)
|--------------------------------------------------------------------------
|
| driver    log    writes the message to the application log (local, and until a gateway is
|                  contracted: sender IDs and the WhatsApp Business account are owner items K-0-03)
|           array  keeps messages in memory, for tests
|           webpush  web push to the browser's push service (K-4-13), with the keys below
|           mail   email through Laravel's mailer (config/mail.php: MAIL_MAILER=smtp and the MAIL_*
|                  settings, or a provider's transport); email only
|           (a local SMS aggregator and a WhatsApp provider are added as drivers when chosen)
| cost      estimated cost of one message in LKR cents, logged with it until the provider reports
|           the real cost: WhatsApp about USD 0.002, local SMS LKR 0.60-1.10 (06 §2)
*/

return [
    // The website, for the links in emails (never in SMS or WhatsApp: BR11). The first FRONTEND_URL.
    'website_url' => rtrim(explode(',', (string) env('FRONTEND_URL', 'http://localhost:3000'))[0], '/'),

    'channels' => [
        'whatsapp' => ['driver' => env('WHATSAPP_DRIVER', 'log'), 'cost' => 60],
        'sms' => ['driver' => env('SMS_DRIVER', 'log'), 'cost' => 85],
        'email' => ['driver' => env('EMAIL_MESSAGE_DRIVER', 'log'), 'cost' => 0],
        'push' => ['driver' => env('PUSH_DRIVER', 'webpush'), 'cost' => 0],
    ],

    /*
    | Web push (K-4-13, NTF-02). Off until both keys are set (and while the `web_push` flag is off).
    | Make a pair with `php artisan notifications:push-keys`; changing it later stops every device's
    | alerts until the member turns them on again.
    */
    'push' => [
        // VAPID keys, base64url: the public key goes to the browser when it subscribes.
        'public_key' => env('WEBPUSH_PUBLIC_KEY'),
        'private_key' => env('WEBPUSH_PRIVATE_KEY'),
        // How a push service reaches us about our messages (RFC 8292): a mailto: or https: address.
        'subject' => env('WEBPUSH_SUBJECT') ?: 'https://marketeka.com',
        // The push services we send to, by host. The API calls the endpoint a browser gives it, so
        // nothing else is allowed (no requests to our own network). Chrome and other Chromium
        // browsers, Firefox, Safari, Edge [NV: check the list against the browsers in use before launch].
        'services' => [
            'fcm.googleapis.com',
            'updates.push.services.mozilla.com',
            'web.push.apple.com',
            '*.notify.windows.com',
        ],
        // Seconds a push service keeps a message for a device that is away: a day [A].
        'ttl' => 86_400,
        // Seconds to wait for a push service.
        'timeout' => 5,
        // Failures in a row (not "gone") after which a subscription is removed [A].
        'max_failures' => 3,
        // Devices with alerts on, per member: the one unused longest makes room for a new one [A].
        'max_devices' => 10,
        // Quiet hours (K-4-14), in the market's time: alerts on devices come without sound or
        // vibration, for members who keep quiet hours on (the default) [A].
        'quiet' => ['from' => '22:00', 'to' => '07:00'],
    ],
];
