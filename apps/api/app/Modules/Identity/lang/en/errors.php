<?php

declare(strict_types=1);

// Errors of member sign-in (K-1-11), as API messages.
return [
    'invalid_phone' => 'Enter a Sri Lankan mobile number, such as 077 123 4567.',
    'bot_check_failed' => 'Please confirm you are not a robot, then try again.',
    'otp_not_sent' => 'We could not send a code right now. Please try again in a few minutes.',
    'otp_expired' => 'This code has expired or a newer one was sent. Ask for a new code.',
    'otp_wrong' => 'That code is not right. One try left.|That code is not right. :count tries left.',
    'otp_no_tries_left' => 'That code is not right. Wait 10 minutes, then ask for a new code.',
    'account_closed' => 'This account cannot sign in. Please contact Marketeka support.',
    'reason_required' => 'Please give the reason in a full sentence (at least 10 characters).',
    // Profile, consents and devices (K-1-13, K-1-14).
    'name_length' => 'Use :min to :max letters for your name.',
    'name_letters' => 'A name needs letters.',
    'name_contact' => 'A name cannot contain a phone number, an email address or a link.',
    'district_unknown' => 'Choose a district from the list.',
    'document_changed' => 'A newer version was published while you were reading. Read it, then accept again.',
    'age_required' => 'Confirm that you are 18 or older.',
    'current_device' => 'This is the device you are using. To leave it, sign out.',
    'reverification_required' => 'For your safety, confirm it is you with a new code first.',
    'no_phone' => 'Your account has no verified mobile number or email address.',
    // Adding a number (K-2-07).
    'phone_already_yours' => 'This number is already on your account.',
    'phone_limit' => 'You can have up to :max numbers on your account.',
    'phone_taken' => 'This number is on another Marketeka account. Remove it there first, or sign in with it.',
    // Removing a number or the email address (security review, 9 Dec 2026).
    'phone_not_found' => 'This number is not on your account.',
    'last_sign_in' => 'This is the only way you can sign in. Add another number or an email address first.',
    'no_email' => 'Your account has no email address.',
    // Email and Google (K-1-12).
    'invalid_email' => 'Enter an email address, such as name@example.com.',
    'email_already_yours' => 'This email address is already on your account.',
    'email_taken' => 'This email address is on another Marketeka account. Sign in with it instead.',
    'google_failed' => 'Signing in with Google did not work. Try again, or sign in with your mobile number or email.',
    'google_email_taken' => 'This email address already has a Marketeka account. Sign in with a code to your email instead.',
    // Business verification (K-5-01).
    'verification_pending' => 'Your papers are already with our team. We will tell you when they are checked.',
    'verification_decided' => 'This verification was already decided.',
    // A member's identity check (K-5-10).
    'identity_verified' => 'Your identity is already checked.',
    'identity_name' => 'Give your name, 2 to 120 characters, as your identity paper shows it.',
    'identity_number' => 'Give the number as the paper shows it: letters and digits.',
    'identity_photo' => 'Send a photo (JPEG, PNG or WebP) of the paper.',
    'verification_not_approved' => 'Only a verified business can have its badge withdrawn.',
];
