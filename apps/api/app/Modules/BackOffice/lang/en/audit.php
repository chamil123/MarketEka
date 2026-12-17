<?php

declare(strict_types=1);

// The audit log viewer. Shared with every page as `t.audit`. Every action written with
// AuditLog::record() needs a label under `actions` (tests/Feature/BackOffice/AuditLogTest.php).
return [
    'title' => 'Audit log',
    'entry' => 'Audit entry #:id',
    'append_only' => 'Entries cannot be changed or deleted, by anyone.',
    'nothing_recorded' => 'No values recorded.',

    'columns' => [
        'at' => 'When',
        'actor' => 'Who',
        'action' => 'What',
        'subject' => 'On what',
        'ip' => 'From address',
    ],

    'fields' => [
        'reason' => 'Reason',
        'before' => 'Before',
        'after' => 'After',
        'user_agent' => 'Browser',
        'request_id' => 'Request id',
        'at_utc' => 'Time in UTC',
    ],

    'filters' => [
        'actor_type' => 'Who',
        'action' => 'What',
        'from' => 'From date',
        'to' => 'To date',
        'any_action' => 'Any action',
        'all_of' => 'All :group actions',
    ],

    'actor_types' => [
        'staff' => 'Staff',
        'user' => 'Member',
        'guest' => 'Not signed in',
        'system' => 'System',
    ],

    // Labels of the first part of an action (staff.signed_in), for "all ... actions".
    'groups' => [
        'identity' => 'member sign-in',
        'platform' => 'platform',
        'catalogue' => 'catalogue',
        'staff' => 'staff sign-in and account',
        'trust' => 'appeals, second looks, reports, reviews and legal requests',
    ],

    'subject_types' => [
        'user' => 'Member',
        'flag' => 'Feature flag',
        'setting' => 'Setting',
        'place' => 'Place',
        'synonym' => 'Search synonym',
        'category' => 'Category',
        'field' => 'Form field',
        'attribute' => 'Field',
        'option' => 'Option',
        'staff_user' => 'Staff account',
        'legal_document' => 'Legal document',
        'listing' => 'Ad',
        'appeal' => 'Appeal',
        'check' => 'Second look',
        'report' => 'Report',
        'review' => 'Review',
        'legal_request' => 'Legal request',
        'verification' => 'Business verification',
        'id_check' => 'Identity check',
        'price' => 'Price',
        'order' => 'Order',
        'page' => 'Help page',
        'safety_notice' => 'Safety advice',
        'rule_code' => 'Posting rule',
        'canned_reply' => 'Canned reply',
        'backup' => 'Backup',
        'business' => 'Business',
    ],

    'actions' => [
        'identity' => [
            'member' => [
                'created' => 'Member account created',
                'signed_in' => 'Member signed in',
                'profile_updated' => 'Member changed their profile',
                'new_device' => 'Member signed in on a new device',
                'reverified' => 'Member confirmed it was them with a new code',
                'viewed' => 'Staff opened the account of a member',
                'sessions_ended' => 'Staff signed a member out of every device',
            ],
            'otp' => [
                'locked' => 'Sign-in code locked after wrong tries',
                'volume_alert' => 'Sign-in codes over the hourly alert level',
            ],
            'phone' => [
                'added' => 'Member added a verified number',
                'removed' => 'Member removed a number from their account',
                'released' => 'Staff released a number from a member\'s account',
            ],
            'email' => [
                'added' => 'Member added a verified email address',
                'changed' => 'Member changed their email address',
                'removed' => 'Member removed their email address',
            ],
            'session' => [
                'ended' => 'Member signed out one of their devices',
                'ended_others' => 'Member signed out all their other devices',
            ],
            'legal' => [
                'drafted' => 'Legal document version drafted',
                'updated' => 'Legal document draft changed',
                'published' => 'Legal document version published',
            ],
            'verification' => [
                'submitted' => 'Member sent business papers to be verified',
                'viewed' => 'Staff opened a business\'s papers',
                'approved' => 'Business verified',
                'rejected' => 'Business not verified',
                'revoked' => 'Business\'s "Verified business" badge withdrawn',
            ],
            'id_check' => [
                'submitted' => 'Member sent an identity paper to be checked',
                'viewed' => 'Staff opened a member\'s identity paper',
                'approved' => 'Member\'s identity checked',
                'rejected' => 'Member\'s identity not checked',
                'revoked' => 'Member\'s "ID checked" mark withdrawn',
            ],
        ],
        'business' => [
            'team' => [
                'invited' => 'Business owner invited someone to the team',
                'invitation_cancelled' => 'Business owner cancelled an invitation to the team',
                'joined' => 'Member joined a business\'s team',
                'declined' => 'Member declined an invitation to a business\'s team',
                'role_changed' => 'Business owner gave a team member another role',
                'removed' => 'Business owner removed a member from the team',
                'left' => 'Member left a business\'s team',
                'closed' => 'Business closed: its team ended and its invitations were cancelled',
            ],
            'ads' => [
                'moved' => 'Team member paused, put back, marked sold or renewed several of the business\'s ads',
                'prices_changed' => 'Team member changed the prices of several of the business\'s ads',
                'flagged' => 'Team member marked several of the business\'s ads reserved or set them to renew by themselves',
            ],
            'import' => [
                'created' => 'Team member made drafts from a stock file',
            ],
        ],
        'billing' => [
            'refund' => [
                'requested' => 'Refund asked for',
                'approved' => 'Refund approved and sent to the payment gateway',
                'failed' => 'Refund approved, but the payment gateway refused it',
                'rejected' => 'Refund rejected',
                'not_delivered' => 'Refund given automatically: a boost could not run as sold',
            ],
            'outage' => [
                'recorded' => 'Outage recorded; boosts given the time again',
            ],
            'promo' => [
                'created' => 'Promo code published',
                'stopped' => 'Promo code stopped',
            ],
            'bank_transfer' => [
                'confirmed' => 'Bank transfer for a plan recorded as received',
            ],
            'credit' => [
                'granted' => 'Free boosts given to a member by staff',
            ],
            'price' => [
                'scheduled' => 'Price published',
                'cancelled' => 'Price withdrawn before it started',
            ],
            'order' => [
                'granted' => 'Boost given free by staff',
            ],
        ],
        'listings' => [
            'listing' => [
                'approved' => 'Ad approved',
                'approved_by_rules' => 'Ad approved by the risk rules, without a person',
                'returned' => 'Ad returned to the seller',
                'removed' => 'Ad removed',
                'reinstated' => 'Ad put back live after an appeal or a second look',
            ],
        ],
        'trust' => [
            'appeal' => [
                'sent' => 'Seller appealed a decision',
                'upheld' => 'Appeal upheld: the decision stands',
                'overturned' => 'Appeal overturned: the ad is live',
            ],
            'sanction' => [
                'warned' => 'Member warned',
                'suspended' => 'Member suspended',
                'banned' => 'Member banned',
                'posting_blocked' => 'New ads blocked after strikes',
                'lifted' => 'Sanction lifted',
                'ended' => 'Suspension ended on its date',
            ],
            'check' => [
                'confirmed' => 'Second look: decision confirmed',
                'reversed' => 'Second look: decision reversed',
            ],
            'report' => [
                'viewed' => 'Staff opened a report and the messages it is about',
                'dismissed' => 'Reports closed: no rule broken',
                'actioned' => 'Reports closed: action taken',
            ],
            'review' => [
                'published' => 'Review published',
                'hidden' => 'Review hidden under a review rule',
                'kept' => 'Reported review kept on the site',
            ],
            'legal' => [
                'opened' => 'Legal request entered, and what it names held',
                'target_added' => 'Legal request: one more member, ad or conversation named',
                'hold_set' => 'Legal hold changed',
                'hold_released' => 'Legal hold ended',
                'taken_down' => 'Ad taken down under a legal request',
                'copy_asked' => 'Legal request: copy of a member\'s data asked for',
                'answered' => 'Legal request answered',
                'refused' => 'Legal request refused',
            ],
        ],
        'retention' => [
            'run' => 'Retention periods applied',
        ],
        'backup' => [
            'made' => 'Database backed up',
            'drilled' => 'Restore drill run',
        ],
        'privacy' => [
            'disclosure' => [
                'requested' => 'Copy of a member\'s data asked for an authority',
                'ready' => 'Copy of a member\'s data for an authority prepared',
                'downloaded' => 'Copy of a member\'s data for an authority downloaded',
            ],
            'export' => [
                'requested' => 'Copy of a member\'s data asked for',
                'ready' => 'Copy of a member\'s data prepared',
                'downloaded' => 'Copy of a member\'s data downloaded',
            ],
            'account' => [
                'closed' => 'Member account closed',
                'erased' => 'Closed account\'s data erased',
            ],
        ],
        'platform' => [
            'flag' => [
                'updated' => 'Feature flag switched',
            ],
            'setting' => [
                'updated' => 'Setting changed',
            ],
        ],
        'catalogue' => [
            'place' => [
                'created' => 'Place created',
                'updated' => 'Place changed',
            ],
            'synonym' => [
                'created' => 'Search synonym group created',
                'updated' => 'Search synonym group changed',
            ],
            'page' => [
                'created' => 'Help page created',
                'updated' => 'Help page changed',
            ],
            'safety_notice' => [
                'updated' => 'Safety advice changed',
            ],
            'rule_code' => [
                'updated' => 'Posting rule wording changed',
            ],
            'canned_reply' => [
                'created' => 'Canned reply created',
                'updated' => 'Canned reply changed',
            ],
            'category' => [
                'created' => 'Category created',
                'updated' => 'Category changed',
                'fields_copied' => 'Form fields copied',
            ],
            'field' => [
                'created' => 'Field added to a form',
                'updated' => 'Form field changed',
                'moved' => 'Form field moved',
            ],
            'attribute' => [
                'created' => 'Field created',
                'updated' => 'Field changed',
            ],
            'option' => [
                'created' => 'Option created',
                'updated' => 'Option changed',
            ],
        ],
        'staff' => [
            'signed_in' => 'Signed in',
            'signed_out' => 'Signed out',
            'sign_in_failed' => 'Sign-in failed',
            'sign_in_refused' => 'Sign-in refused: account suspended',
            'totp_failed' => 'Wrong sign-in code',
            'totp_enrolled' => 'Set up two-step sign-in',
            'session_ended' => 'Session ended',
            'account' => [
                'created' => 'Staff account created',
                'suspended' => 'Staff account suspended',
            ],
        ],
    ],
];
