<?php

declare(strict_types=1);

// Errors of contacting a seller (K-4-03), as API messages.
return [
    'no_phone' => 'This seller takes messages in chat only.',
    'bot_check_failed' => 'Please confirm you are not a robot, then try again.',
    'own_ad' => 'This is your own ad.',
    'member_unavailable' => 'This member can no longer be reached on Marketeka.',
    'conversation_closed' => 'This conversation is closed.',
    'blocked_by_you' => 'You blocked this member. Unblock them to write again.',
    'message_empty' => 'Write a message first.',
    'message_too_long' => 'A message can be at most :max letters long.',
    // Photos in chat (K-5-12).
    'image_too_early' => 'You can send a photo here once the other person has written to you.',
    // Offers in chat (K-5-13).
    'offer_ad_ended' => 'This ad is no longer on the site, so no offer can be made for it.',
    'offer_invalid' => 'Give a price in whole rupees, from 1 to :max.',
    'offer_own' => 'This is your own offer. The other person answers it.',
    'offer_closed' => 'This offer is no longer open.',
    'photo_rejected' => [
        'not_an_image' => 'Send a photo: JPEG, PNG or WebP.',
        'too_large' => 'This photo is too large. Choose a smaller one.',
        'too_small' => 'This photo is too small to read. Choose a larger one.',
        'unreadable' => 'This photo could not be read. Try another one.',
    ],
];
