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
| team               A verified business's team (K-5-02, BIZ-03): at most `max_members` people,
|                    the owner and the invitations waiting included [A], or its plan's
|                    `team_members` once the `plan_limits` flag is on; an invitation waits
|                    `invitation_days` days for an answer [A]. Ended invitations are deleted after
|                    `team_invitations` (config/retention.php).
| leads              A business's lead inbox (K-5-04, BIZ-05): `per_page` leads a page; a buyer's
|                    message without an answer for `unanswered_minutes` makes the lead "waiting
|                    over an hour" in the overview (09 §5.10) and tells the team once
|                    (`business:lead-alerts`, every 5 minutes) [A]. The team's typical response
|                    time is the median over the last `response_days` days, shown once at least
|                    `response_min` leads were answered [A]. Leads are deleted 12 months after
|                    their last activity (config/retention.php `leads`).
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
    'team' => [
        'max_members' => 10,
        'invitation_days' => 7,
    ],
    'leads' => [
        'per_page' => 20,
        'unanswered_minutes' => 60,
        'response_days' => 90,
        'response_min' => 5,
    ],
    // A business's ads and its team's tools on many at once (K-5-05) [A]: a page holds as many ads
    // as one change may name, so "choose all on this page" is one change.
    'ads' => [
        'per_page' => 50,
        'bulk_max' => 50,
    ],
    // A business's stock files (K-5-06, LST-12) [A]: a file holds at most `max_rows` ads and
    // `max_bytes`; a member's page lists their `list` newest files. Rows are deleted after
    // `import_rows`, files after `import_jobs` (config/retention.php).
    'imports' => [
        'max_rows' => 200,
        'max_bytes' => 2 * 1024 * 1024,
        'list' => 20,
    ],
    // A business's analytics (K-5-08, BIZ-04) [A]: the periods offered, in days, the default first.
    'figures' => [
        'periods' => [30, 7, 90],
    ],
];
