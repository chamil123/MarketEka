<?php

declare(strict_types=1);

// Help pages, safety advice and rule texts (K-4-21, ADM-05): the back office's content screens.
return [
    'back' => 'Back to the list',
    'statuses' => [
        'active' => 'Active',
        'retired' => 'Retired',
    ],
    'status' => 'Status',
    'page_title' => 'Title',
    'updated' => 'Last changed',
    'saved' => 'Saved. The website shows the change within the hour.',
    'languages' => [
        'en' => 'English',
        'si' => 'Sinhala',
        'ta' => 'Tamil',
    ],

    'pages' => [
        'title' => 'Help pages',
        'intro' => 'The pages of the help centre and the about page, in three languages. The website shows the active ones; a retired page is kept but no longer shown. Nothing is ever deleted.',
        'search' => 'Search addresses and titles',
        'add' => 'Add a help page',
        'new_title' => 'New help page',
        'group' => 'Where',
        'groups' => [
            'help' => 'Help centre',
            'about' => 'About page',
        ],
        'key' => 'Address',
        'key_help' => 'The end of its address: /help/your-words. Lower-case letters, digits and hyphens. It cannot change later, because links use it.',
        'position' => 'Order',
        'position_help' => 'Lower numbers come first in the help centre.',
        'summary_help' => 'One line, shown under the title in the help centre.',
        'body_help' => 'Plain text: a blank line between paragraphs, "## " before a heading, "- " before each item of a list. Nothing becomes a link.',
        'status_help' => 'Retired: the page is no longer shown. The about page cannot be retired.',
        'view' => 'See it on the website',
    ],

    'safety' => [
        'title' => 'Safety advice',
        'intro' => 'The advice for each kind of ad: its title, the short advice on ad pages and at the top of conversations, and the checklist "Before you pay" in the safety centre. Which categories use a topic is set on the category.',
        'search' => 'Search topics and titles',
        'key' => 'Topic',
        'used_by' => 'Used by',
        'categories' => '{0} No category|{1} 1 category|[2,*] :count categories',
        'short_help' => 'One or two sentences: the box on ad pages and in chat.',
        'checklist_help' => 'One item per line, the same number of items in each language.',
    ],

    'replies' => [
        'title' => 'Canned replies',
        'intro' => 'Ready notes that moderators send a seller with a return or a removal, in the three languages: the seller reads the one in their own language. A reply goes with one rule, or with any rule.',
        'search' => 'Search keys and texts',
        'add' => 'Add a reply',
        'new_title' => 'New canned reply',
        'key' => 'Key',
        'key_help' => 'Lower-case letters, digits and underscores, such as c04_blurry. It cannot change later.',
        'rule' => 'Rule',
        'any_rule' => 'Any rule',
        'rule_help' => 'Offered when this rule is chosen; empty: offered with any rule.',
        'text_help' => 'One sentence that says exactly what to change, 10 to 500 characters.',
        'status_help' => 'Retired: no longer offered. Nothing is ever deleted.',
    ],

    'rules' => [
        'title' => 'Rule texts',
        'intro' => 'The wording of the posting rules: what sellers read on the rules page and in every decision. What a rule does (its decision, severity and appeals) comes from the policy pack and is only shown here.',
        'search' => 'Search codes and titles',
        'code' => 'Code',
        'group' => 'Kind of rule',
        'decision' => 'Decision',
        'decisions' => [
            'return' => 'Returned to fix',
            'remove' => 'Removed',
            'account' => 'Action on the account',
        ],
        'severity' => 'Severity',
        'severities' => [
            'minor' => 'Minor',
            'major' => 'Major',
            'severe' => 'Severe',
        ],
        'no_fix' => 'An ad cannot be fixed for this rule, so it has no "how to fix it".',
        'reason_help' => 'Sellers read these words in decisions: say why they change. The audit log keeps the words before and after.',
    ],
];
