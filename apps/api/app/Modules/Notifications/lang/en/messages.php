<?php

declare(strict_types=1);

// Message templates (K-1-24). SMS in Sinhala or Tamil fits 70 characters per message, so keep
// them short (tests/Feature/Notifications/NotifierTest.php checks). No links, ever (BR11).
// Every one-time code ends with the warning of 06 §2.
return [
    'otp' => 'Your Marketeka code is :code. Never share this code. We never ask for it.',
    // A one-time code by email (K-1-12): typed on the site, never a link (BR11).
    'otp_email' => 'Your Marketeka code is :code

Type it on the Marketeka page where you asked for it. It works for :minutes minutes.

Never share this code. Marketeka never asks for it, by phone, chat or email.

If you did not ask for a code, ignore this email: nothing changes without it.

Marketeka',
    // The member's email address was replaced (K-1-12, 12 §1.3): to the old address.
    'email_changed' => 'The email address of your Marketeka account was changed to :email.

If you did not do this, sign in with your mobile number and check your account, or write to Marketeka support.

Marketeka',
    // A number was added to the account (12 §1.3): to the member's other number and email.
    'phone_added' => 'The number :phone was added to your Marketeka account. Not you? Sign out other devices in Account, Devices, and tell support.',
    // An email address was added to or changed on the account (12 §1.3): to the member's phone, without the address.
    'email_set' => 'The email address of your Marketeka account was changed. Not you? Sign out other devices in Account, Devices, and tell support.',
    // A number left the account (security review, 9 Dec 2026): to that number, the member's other number and email.
    'phone_removed' => 'The number :phone was removed from your Marketeka account. Not you? Sign out other devices in Account, Devices, and tell support.',
    // Staff released a number that is now someone else's (users.sessions_reset).
    'phone_released' => 'Marketeka support removed the number :phone from your account, because someone else uses it now. Questions? Write to support.',
    // The email address was removed (K-1-12): to the member's number and the old address.
    'email_removed' => 'The email address was removed from your Marketeka account. Not you? Sign out other devices in Account, Devices, and tell support.',
    // A sign-in from a device the member has not used before (K-1-14, 12 §1.3).
    'new_sign_in' => 'New sign-in to your Marketeka account: :device, :time. Not you? Sign that device out in Account, Devices.',
    // A notice by email (K-2-22): its title, what happened and what to do, and the page. Email may carry the link; SMS never.
    'notice_email' => ':title

:text

:link

Marketeka',
    // Critical account notices by SMS (K-2-22, NTF-04): the member cannot sign in to read them. One SMS each; no link.
    'sms_account_suspended' => 'Your Marketeka account is suspended until :date (rule :code). Ask support.',
    'sms_account_suspended_open' => 'Your Marketeka account is suspended (rule :code) while we check it.',
    'sms_account_banned' => 'Your Marketeka account is closed (rule :code). Ask support if this is wrong.',
    'sms_account_restored' => 'Your Marketeka account is active again. You can sign in.',
    // An alert to the people on call (K-1-05): what went wrong, its kind and when. Sent in English [A].
    'ops_alert' => 'Marketeka alert (:key), :time

:summary

The same alert is not sent again for :minutes minutes; the log keeps every one.',
];
