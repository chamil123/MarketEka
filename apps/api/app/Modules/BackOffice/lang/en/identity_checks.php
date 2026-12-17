<?php

declare(strict_types=1);

// Members' identity checks (K-5-10). Shared with every page as `t.identity_checks`; the same keys
// as `businesses`, whose pages show them.
return [
    'title' => 'Identity checks',
    'intro' => 'Members who sent their identity card, passport or driving licence, the oldest first. Check that the name and the end of the number match the paper and that the paper looks real and current, then mark the identity as checked or say why not. The member reads the reason in their language and can send a new photo. The photos are deleted 30 days after the decision.',
    'empty' => 'Nothing here.',
    'waiting' => '{0} No identity check waiting.|{1} One identity check waiting.|[2,*] :count identity checks waiting.',
    'one' => 'Identity check: :name',
    'back' => 'Back to identity checks',
    'columns' => [
        'name' => 'Name on the paper',
        'document' => 'Paper',
        'photos' => 'Photos',
        'status' => 'Status',
        'submitted_at' => 'Sent',
        'reviewed_at' => 'Decided',
    ],
    'filters' => [
        'status' => 'Status',
    ],
    'statuses' => [
        'pending' => 'Waiting',
        'approved' => 'Checked',
        'rejected' => 'Not checked',
        'revoked' => 'Mark withdrawn',
        'withdrawn' => 'Ended (account closed)',
    ],
    'sections' => [
        'business' => 'What the member says',
        'member' => 'Member',
        'papers' => 'Identity paper',
        'decision' => 'Decision',
    ],
    'fields' => [
        'name' => 'Name on the paper',
        'number_end' => 'Number ends with',
        'document' => 'Paper sent',
        'submitted_at' => 'Sent',
        'member_name' => 'Name shown',
        'member_since' => 'Member since',
        'phone_verified' => 'Verified phone number',
        'yes' => 'Yes',
        'no' => 'No',
        'unnamed' => 'No name given',
        'none' => '—',
        'open_member' => 'Open the member\'s account',
    ],
    'documents' => [
        'privacy' => 'A private identity paper: view it here only. Do not download, copy or share it.',
        'photo' => 'Photo :n of the paper',
        'processing' => 'Photo :n is being cleaned. Reload the page in a moment.',
        'failed' => 'Photo :n could not be read.',
        'deleted' => 'The photos were deleted 30 days after the decision.',
    ],
    'actions' => [
        'approve' => 'Mark as checked',
        'approve_title' => 'Mark this identity as checked?',
        'approve_message' => 'The member\'s ads, profile and chats say "ID checked". Nothing else changes for them. The member is told.',
        'reject' => 'Do not mark',
        'reject_title' => 'Why not mark this identity as checked?',
        'reason' => 'Reason the member reads',
        'note' => 'Note to the member (optional)',
        'note_hint' => 'In plain words. The member sees it with the reason.',
        'revoke' => 'Withdraw the mark',
        'revoke_title' => 'Withdraw the "ID checked" mark?',
        'revoke_message' => 'The mark leaves the member\'s ads, profile and chats at once. The member is told, without your reason. Write the reason for the audit log.',
    ],
    'decided' => ':status by :name, :at.',
    'decided_by_system' => ':status by the system, :at.',
    'superseded' => 'The member sent a newer paper since: this is an earlier check.',
    'view_only' => 'Already decided.',
    'done' => [
        'approved' => 'The identity is marked as checked.',
        'rejected' => 'The identity was not marked; the member is told why.',
        'revoked' => 'The "ID checked" mark was withdrawn.',
    ],
];
