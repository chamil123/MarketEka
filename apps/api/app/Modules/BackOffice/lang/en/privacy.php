<?php

declare(strict_types=1);

// The data-request tracker (K-4-18). Shared with every page as `t.privacy`.
return [
    'title' => 'Data requests',
    'intro' => 'Members ask for a copy of their data or to close their account from their account page. Each must be answered within a month: the due date. A closed account\'s data is erased :days days after it closed.',
    'empty' => 'No requests.',
    'one' => 'Request :id',
    'back' => 'All data requests',

    'new' => [
        'title' => 'A request that came by email or letter',
        'help' => 'Find the member first, and copy the member id from their page. Say how the request came and how you made sure it is from them.',
        'member' => 'Member id',
        'find' => 'Find a member',
        'export' => 'Prepare a copy of their data',
        'deletion' => 'Close their account',
        'export_title' => 'Prepare a copy of this member\'s data?',
        'export_message' => 'A copy is prepared now. The member is told when it is ready and can download it from their account.',
        'deletion_title' => 'Close this member\'s account?',
        'deletion_message' => 'Their ads leave the site, they are signed out everywhere, and their data is erased :days days from now. This cannot be undone.',
    ],

    'columns' => [
        'type' => 'Request',
        'member' => 'Member',
        'status' => 'Status',
        'source' => 'Came from',
        'created_at' => 'Received',
        'due_at' => 'Due',
    ],

    'filters' => [
        'status' => 'Status',
        'type' => 'Request',
    ],

    'types' => [
        'export' => 'Copy of their data',
        'deletion' => 'Close the account',
    ],

    'statuses' => [
        'open' => 'Open',
        'done' => 'Done',
    ],

    'sources' => [
        'member' => 'Their account',
        'staff' => 'Entered by staff',
    ],

    'held' => 'Held by a legal request',
    'overdue' => 'Overdue',
    'no_name' => 'No name',

    'fields' => [
        'staff' => 'Entered by',
        'note' => 'How it came',
        'completed_at' => 'Done',
        'file' => 'The copy',
        'file_ready' => ':size, until :until',
        'file_gone' => 'No longer kept',
        'downloaded_at' => 'Last downloaded',
        'summary' => 'Erased, rows per part',
        'erase_on' => 'Data erased on',
    ],

    'download' => 'Download the copy',
    'download_title' => 'Download this member\'s data?',
    'download_message' => 'The copy holds their numbers and messages. Download it only to hand it to them, and say why. Your download is recorded.',

    'done' => [
        'export' => 'The copy is being prepared. The member will be told when it is ready.',
        'deletion' => 'The account is closed. Its data will be erased on the due date.',
    ],

    'errors' => [
        'type' => 'Choose what the member asked for.',
        'member' => 'No member has this id. Copy it from the member\'s page.',
        'reason' => 'Say how the request came and how you checked it is from the member (at least 10 letters).',
    ],
];
