<?php

declare(strict_types=1);

// Errors of appeals and second looks (K-2-19), as API and back-office messages.
return [
    'appeal_none' => 'There is no decision on this ad to appeal.',
    'appeal_rule' => 'Decisions under this rule are not appealed here. Please contact support if you have questions.',
    'appeal_expired' => 'The days to appeal this decision are over.',
    'appeal_sent' => 'You have already appealed this decision.',
    'appeal_text' => 'Please say why the decision is wrong, in :min to :max characters.',
    'appeal_decided' => 'This appeal has already been decided or closed.',
    'appeal_own_decision' => 'You made this decision, so another moderator must decide the appeal.',
    'check_done' => 'This check has already been done or closed.',
    'check_own_decision' => 'You made this decision, so another moderator must check it.',
    'note_required' => 'Please write a full sentence for the seller (at least 10 characters).',
    'reason_required' => 'Please give the reason in a full sentence (at least 10 characters).',
    'sanction_rule' => 'Choose a rule for what cannot be published, or for the account.',
    'sanction_days' => 'Choose between 1 and :max days, or until lifted.',
    'sanction_not_active' => 'This sanction is no longer in force.',
    'report_details' => 'Please say what happened, in :min to :max characters.',
    'report_details_long' => 'Please keep it to :max characters.',
    // The reports queue (K-4-08)
    'report_own' => 'You cannot report your own ad.',
    'report_decided' => 'These reports have already been decided.',
    'report_note' => 'Please keep the note to :max characters.',
    'report_rule' => 'Choose the rule that was broken.',
    'report_self' => 'You cannot report yourself.',
    // Legal requests (K-4-20)
    'legal_kind' => 'Choose what the request asks for.',
    'legal_channel' => 'Choose how the request came.',
    'legal_authority' => 'Say who sent the request, in :min to :max characters.',
    'legal_reference' => 'Give the request\'s reference, in up to :max characters.',
    'legal_scope' => 'Copy what the request asks for, in :min to :max characters.',
    'legal_received' => 'Give the date the request was received. It cannot be in the future.',
    'legal_hold' => 'Choose a date from tomorrow up to :max days from today.',
    'legal_targets' => 'Name at least one member, ad or conversation by its reference.',
    'legal_target_type' => 'Choose a member, an ad or a conversation.',
    'legal_target_unknown' => 'Nothing was found for: :refs.',
    'legal_target_named' => 'The request already names this.',
    'legal_closed' => 'This request has already been answered or refused.',
    'legal_done' => 'This has already been done for this request.',
    'legal_summary' => 'Say what was given, or why not, in :min to :max characters.',
];
