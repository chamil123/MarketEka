<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Members' accounts and devices (K-1-13, K-1-14)
|--------------------------------------------------------------------------
|
| device_cookie      A long-lived, random id for each browser, so a sign-in from a device the
|                    member has not used before can be told apart (new-device alerts, 12 §1.3).
|                    HttpOnly; its value is stored only as a keyed hash.
| device_cookie_days How long a browser keeps that id.
| max_phones         Verified numbers a member may hold (K-2-07): the one they signed up with
|                    and others they add by a code, for their ads.
| reverify_minutes   After a member confirms it is them with a fresh code, sensitive changes
|                    (phone number, account deletion) are allowed for this long (12 §1.3).
| replies            How a member answers buyers (K-4-09, TRS-05), computed every night by
|                    `messaging:reply-facts`: of the conversations buyers started in the last
|                    `days` days, each given `settle_hours` to be answered (a blocked one does not
|                    count), how many they answered and how long they usually took (the median).
|                    Buyers see it once a member has `min_conversations` of them [A], while the
|                    `reply_facts` flag is on.
| verification       A business's papers for the "Verified business" badge (K-5-01, BIZ-01):
|                    photos of a registration certificate, at most `max_documents`, each up to
|                    `max_bytes`, kept on `disk` (private) and cleaned like ad photos before staff
|                    see them. They are deleted `verification_documents` (config/retention.php)
|                    after the decision; the outcome, the document's kind and the last four
|                    characters of its number stay [A].
| shop               A verified business's shop page (K-5-03, BIZ-02): its text up to `about_max`
|                    characters, at most `max_branches` branches [A]. The logo is an image like an
|                    ad photo (config/media.php `logos`), cleaned of metadata by a worker.
|
| How long a website session lasts when idle is config/session.php `lifetime` (30 days, 12 §1.3).
*/

return [
    'device_cookie' => 'marketeka_device',
    'device_cookie_days' => 730,
    'reverify_minutes' => 10,
    'max_phones' => 3,
    'replies' => [
        'days' => 90,
        'settle_hours' => 24,
        'min_conversations' => 5,
    ],
    'verification' => [
        'disk' => env('VERIFICATION_DISK', 'local'),
        'max_documents' => 3,
        'max_bytes' => 10 * 1024 * 1024,
    ],
    'shop' => [
        'about_max' => 1000,
        'max_branches' => 20,
    ],
];
