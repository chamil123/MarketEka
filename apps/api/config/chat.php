<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Chat (K-4-01, MSG-01)
|--------------------------------------------------------------------------
|
| Conversations between a buyer and a seller about one ad. The limits on how many conversations
| and messages a member may start are `first_messages` (`first_messages_new` for a new account)
| and `chat_messages` in config/limits.php; the switch is the `chat` feature flag
| (config/features.php).
*/

return [
    // Letters in one message, after normalising (Text::length counts letters as people see them).
    'message_max' => 2000,

    // Messages in one page of a conversation, and conversations in one page of the inbox.
    'messages_per_page' => 50,
    'conversations_per_page' => 20,

    // How much of the last message the inbox shows, in letters.
    'preview_letters' => 120,

    // An account younger than this many days is new: labelled "New member" in the other side's
    // chat (K-4-05, 09 §5.6), and its new conversations count against `first_messages_new`
    // (K-4-07). The same days as the risk rules' new seller (config/risk.php new_seller).
    'new_member_days' => (int) env('CHAT_NEW_MEMBER_DAYS', 14),

    // A member who has not read a message this many minutes after it arrived is told in the
    // notification centre (and by email when they have a verified address): once per conversation
    // until they open it. Never with the message's text.
    'notify_after_minutes' => (int) env('CHAT_NOTIFY_AFTER_MINUTES', 5),

    // Photos in a conversation (K-5-12, MSG-06), while `chat_images` is on: kept on a private
    // disk, cleaned like ad photos (config/media.php `photos` gives the sizes), read only by the
    // people in the conversation, and by staff when it is reported. Limit: `chat_images`.
    'images' => [
        'disk' => env('CHAT_IMAGES_DISK', 'local'),
        'max_bytes' => 10 * 1024 * 1024,
    ],

    // Offers in a conversation (K-5-13, BUY-04), while `chat_offers` is on: a price in whole
    // rupees, from 1 to `max` [A]. Limit: `chat_offers`.
    'offers' => ['max' => 1_000_000_000],

    // Live delivery (K-4-01 part 2): when broadcasting is Reverb (BROADCAST_CONNECTION=reverb), the
    // website opens a WebSocket to this address and hears "this conversation changed" on the
    // member's private channel, chat.{member}. It is the address browsers use, which may differ
    // from the one the API itself sends to (REVERB_HOST). Without Reverb, the pages ask again
    // every few seconds instead.
    'live' => [
        'host' => env('REVERB_PUBLIC_HOST', env('REVERB_HOST')),
        'port' => (int) env('REVERB_PUBLIC_PORT', env('REVERB_PORT', 443)),
        'scheme' => env('REVERB_PUBLIC_SCHEME', env('REVERB_SCHEME', 'https')),
    ],
];
