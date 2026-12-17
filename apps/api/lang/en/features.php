<?php

declare(strict_types=1);

// Feature flags (config/features.php), as the back office shows them.
return [
    'posting' => [
        'label' => 'New ads',
        'help' => 'Off: nobody can post or renew an ad. For an emergency, such as a flood of scam ads.',
    ],
    'chat' => [
        'label' => 'Chat',
        'help' => 'Off: no new messages can be sent; conversations stay readable.',
    ],
    'otp_whatsapp' => [
        'label' => 'Sign-in codes by WhatsApp',
        'help' => 'Off: codes go by SMS only. For a WhatsApp outage or abuse.',
    ],
    'new_device_alerts' => [
        'label' => 'New-device alerts',
        'help' => 'A message to the phone of a member when a new device signs in to their account. Off: no alerts, for a messaging outage or cost.',
    ],
    'otp_sms' => [
        'label' => 'Sign-in codes by SMS',
        'help' => 'Off: codes go by WhatsApp only. For an SMS-pumping attack.',
    ],
    'otp_email' => [
        'label' => 'Sign-in codes by email',
        'help' => 'Codes to an email address: signing in by email (for people without a Sri Lankan mobile number) and adding an address to an account. Off: the website stops offering email sign-in. For an email outage or abuse.',
    ],
    'google_sign_in' => [
        'label' => 'Sign in with Google',
        'help' => 'On: the sign-in page offers "Continue with Google". Also needs GOOGLE_CLIENT_ID and GOOGLE_CLIENT_SECRET in the server\'s settings. Off at launch.',
    ],
    'ai' => [
        'label' => 'AI features',
        'help' => 'The kill switch for every AI feature (R3). Off: every flow works without AI.',
    ],
    'ai_suggestions' => [
        'label' => 'Details suggested from photos',
        'help' => 'Suggests a new ad\'s brand, model, body type and colour from its photos, read by our own photo reader (no outside service), and what follows from the model. The seller checks every suggestion. Needs "AI features" on too. Off: the details step is as before.',
    ],
    'auto_approve' => [
        'label' => 'Approval by the risk rules',
        'help' => 'On: ads the risk rules find nothing in go live without a person, in categories reviewed by risk. Off (at launch): every ad waits for a person.',
    ],
    'reply_facts' => [
        'label' => 'Reply facts on ads and in chat',
        'help' => 'On: buyers see how a seller usually answers ("Usually replies within an hour · replies to 90% of chats"), once the seller has enough conversations for it to mean something. Off (at launch): the facts are collected every night but not shown.',
    ],
    'business_accounts' => [
        'label' => 'Business accounts and the "Verified business" badge',
        'help' => 'On: members can apply as a business with their registration papers, staff check them, and a verified business shows a "Verified business" badge on its ads, profile and chats. Off (at launch): the form is closed and no badge is shown; applications already made stay in the back office.',
    ],
    'app_push' => [
        'label' => 'Alerts in the apps (registration)',
        'help' => 'On: the Android and iPhone apps can register a device for alerts. Turn on when the apps are released: sending to them comes with the apps.',
    ],
    'web_push' => [
        'label' => 'Alerts on members\' devices (web push)',
        'help' => 'On: members can turn on alerts on their phone or computer and get messages, saved-search alerts and news about their ads there, even when the site is closed. Off: nothing is pushed and the website does not offer it. Also needs the push keys in the server\'s settings.',
    ],
];
