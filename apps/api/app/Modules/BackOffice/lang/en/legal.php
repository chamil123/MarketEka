<?php

declare(strict_types=1);

// The terms of use and the privacy notice in the back office (K-1-13). Shared with every page
// as `t.legal`. Field names come from identity::legal.fields, shared as `t.legal_fields`.
return [
    'title' => 'Terms and privacy',
    'intro' => 'The terms of use and the privacy notice, in versions. A published version never changes. Members accept each new version before they post or chat.',
    'kinds' => [
        'terms' => 'Terms of use',
        'privacy' => 'Privacy notice',
    ],
    'statuses' => [
        'draft' => 'Draft',
        'published' => 'Published',
    ],
    'columns' => [
        'kind' => 'Document',
        'version' => 'Version',
        'status' => 'Status',
        'title' => 'Title',
        'published_at' => 'Published',
        'updated_at' => 'Last changed',
    ],
    'search' => 'Search titles',
    'new' => 'New version: :kind',
    'new_title' => ':kind, new version',
    'version_title' => ':kind, version :version',
    'draft_note' => 'Draft: members do not see it yet. Save as often as you like, then publish.',
    'read_only' => 'Published :date. It cannot change: to change the text, draft a new version.',
    'acceptances' => '{0} No member has accepted it yet.|{1} One member has accepted it.|[2,*] :count members have accepted it.',
    'body_help' => 'Plain text. A blank line between paragraphs, "## " before a heading, "- " before a list item.',
    'summary_help' => 'What changed, in a few sentences. Members read this when they are asked to accept again. Needed from version 2.',
    'create' => 'Create the draft',
    'save' => 'Save the draft',
    'publish' => 'Publish',
    'publish_title' => 'Publish :kind, version :version?',
    'publish_message' => 'From now on, members are asked to accept this version before they post or chat. A published version cannot be changed or withdrawn.',
    'drafted' => 'Draft created.',
    'saved' => 'Draft saved.',
    'published' => 'Version published.',
    'back' => 'All versions',
    'open_draft' => 'Open the waiting draft',
];
