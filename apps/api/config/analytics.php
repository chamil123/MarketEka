<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Product analytics events (K-4-25; 08 §14, 12 §1 "first-party; no advertising trackers")
|--------------------------------------------------------------------------
|
| The only events the API keeps, and the only properties each may carry. Anything else is
| dropped: an unknown event, an unknown property, a value of the wrong kind. Nothing here can
| hold a person's words, number, address or account: properties are choices from a list, short
| keys (`slug`: lower-case letters, digits, `_`, `-`, `.`), yes/no and numbers.
|
|   ['in', [...]]          one of these values
|   ['slug']               a key such as a category's ("cars", "vehicles.cars")
|   ['bool']               true or false
|   ['int', min, max]      a whole number in the range
|   ['number', min, max]   a number in the range
|
| `value`: the property also kept in its own column, for sums and percentiles (a vital's value).
|
| What 08 §14 also asks for is counted elsewhere already: ad views, numbers shown, WhatsApp
| opened, chats and saves per ad (K-4-16); every moderation decision, appeal and its outcome
| (K-2-19's decision record).
*/

return [
    // At most this many events in one request.
    'max_batch' => 20,

    'events' => [
        // Where do sellers give up when posting? A step of the posting form shown (a step is done
        // when the next one is shown), and the ad sent.
        'posting.step' => ['props' => [
            'step' => ['in', ['category', 'photos', 'details', 'place', 'check']],
            'category' => ['slug'],
        ]],
        'posting.submitted' => ['props' => ['category' => ['slug']]],

        // Does search work? A results page shown (its first view in the tab), and a result opened.
        'search.results' => ['value' => 'results', 'props' => [
            'results' => ['int', 0, 10_000_000],
            'page' => ['int', 1, 1000],
            'words' => ['bool'],
            'filters' => ['int', 0, 50],
            'category' => ['slug'],
            'sort' => ['in', ['relevance', 'newest', 'price_asc', 'price_desc']],
        ]],
        'search.click' => ['value' => 'position', 'props' => [
            'position' => ['int', 1, 1000],
            'page' => ['int', 1, 1000],
        ]],

        // Do buyers pass ads on (08 §14 "share")? Share pressed on an ad page, and how: the
        // phone's own share sheet, the link copied, WhatsApp or Facebook. Never which ad.
        'ad.share' => ['props' => [
            'method' => ['in', ['native', 'copy', 'whatsapp', 'facebook']],
        ]],

        // Are warnings read? A chat warning shown, and "Report" opened in a conversation that showed one.
        'chat.warning_shown' => ['props' => ['warning' => ['slug']]],
        'chat.warning_report' => ['props' => ['warning' => ['slug']]],

        // Is it fast for real users? One Core Web Vital of one page view, by page type and network.
        'web_vital' => ['value' => 'value', 'props' => [
            'metric' => ['in', ['LCP', 'INP', 'CLS', 'FCP', 'TTFB']],
            'value' => ['number', 0, 120_000],
            'page' => ['in', ['home', 'results', 'ad', 'other']],
            'network' => ['in', ['slow-2g', '2g', '3g', '4g', 'unknown']],
        ]],
    ],
];
