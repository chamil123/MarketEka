<?php

declare(strict_types=1);

// Errors of business accounts (K-5-01), as API messages.
return [
    'business_verified' => 'Your business is already verified.',
    'name' => 'Give the business name, 2 to 120 characters, as its registration paper shows it.',
    'name_link' => 'A business name cannot contain a link or an email address.',
    'registration_no' => 'Give the registration number as the paper shows it: letters, digits, spaces, slashes or hyphens.',
    'city' => 'Choose a city from the list.',
    'photo_type' => 'Send a photo (JPEG, PNG or WebP) of the paper.',
    // The shop page (K-5-03).
    'shop_not_open' => 'A shop page is for a verified business that is open.',
    'about_long' => 'Keep it to :max characters.',
    'no_contact_in_text' => 'Leave out phone numbers, email and web addresses: buyers reach you through the buttons on your page.',
    'hours' => 'Give the opening and closing times, such as 08:30 and 17:30; it must close after it opens.',
    'branches_many' => 'A shop may list up to :max branches.',
    'branch_name' => 'Give the branch a name of 2 to 80 characters.',
    'branch_address' => 'Give the street address, in 3 to 200 characters.',
    'whatsapp_phone' => 'Choose one of your verified numbers.',
    'logo_type' => 'Send the logo as a JPEG, PNG or WebP image.',
    // Teams (K-5-02).
    'team_phone' => 'Give a Sri Lankan mobile number, such as 077 123 4567.',
    'team_role' => 'Choose manager or agent.',
    'own_number' => 'This is one of your own numbers.',
    'not_business_owner' => 'Only the owner of a business can change its team.',
    'business_not_verified' => 'Your business must be verified before you can invite people to its team.',
    'already_in_team' => 'Someone in your team already has this number.',
    'already_invited' => 'An invitation to this number is already waiting for an answer.',
    'team_full' => 'Your team is full. Its size limit is :max, counting you and the invitations waiting.',
    'invitation_closed' => 'This invitation was cancelled, answered or has expired.',
    'already_in_business' => 'You already own or work for a business on Marketeka. A member belongs to one business at a time: leave it first.',
    'in_a_team' => 'You work for another business\'s team. Leave it before applying for your own business.',
    'no_team' => 'You do not own a business and do not work for one.',
    'owner_stays' => 'The owner stays in the business with their role: they cannot be removed or given another one.',
    'owner_leaves' => 'The owner cannot leave their own business. Closing your account closes the business.',
    // The lead inbox (K-5-04).
    'leads_not_verified' => 'Leads come once your business is verified.',
    'lead_not_yours' => 'Only the owner, the managers and the person this lead is given to can change it.',
    'not_lead_manager' => 'Only the owner and the managers can give a lead to someone.',
    'lead_assignee' => 'Choose someone in your team.',
    // The team's ads (K-5-05).
    'ads_not_verified' => 'The team\'s tools for its ads come once your business is verified.',
    // Stock files (K-5-06).
    'import_not_verified' => 'Stock files can be uploaded once your business is verified.',
    'file_unreadable' => 'This file could not be read. Save it as CSV (UTF-8) or as an Excel workbook (.xlsx), with the headings on the first line.',
    'file_empty' => 'This file has headings but no rows.',
    'file_too_long' => 'A file may hold up to :max ads. Split it into smaller files.',
    'file_no_title' => 'This file has no “title” column. Start from the template for this category.',
    'import_done' => 'The drafts of this file were already made.',
];
