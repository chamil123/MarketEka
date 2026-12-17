<?php

declare(strict_types=1);

// Errors of posting and of an ad's status (K-2-01, K-2-02), as API messages.
return [
    'category_not_found' => 'Choose a category from the list.',
    'category_blocked' => 'Ads of this kind are not allowed on Marketeka. See the posting rules.',
    'ad_type_not_allowed' => 'This category does not take this kind of ad.',
    'account_restricted' => 'Your account cannot post ads right now. Please contact Marketeka support.',
    'posting_blocked' => 'You cannot post new ads until :date, because of earlier decisions on your ads. Your ads on the site stay there.',
    'documents_pending' => 'Accept the terms of use and the privacy notice first.',
    'phone_required' => 'Verify your mobile number first.',
    'verification_unavailable' => 'Ads here need an identity check, which opens soon.',
    'free_limit_reached' => 'Your free ads in :category have reached the limit for a private seller (:max). Mark one as sold, or become a business account (free now).',
    'plan_limit_reached' => 'Your plan allows :max live ads. End or mark one as sold, or choose a bigger plan.',
    'preset_invalid' => 'This value is not one of the choices.',
    'move_not_allowed' => 'This ad cannot do that now.',
    'rule_required' => 'Name the published rule, such as C04.',
    'rule_not_for_return' => 'Rule :code is for ads that cannot be published. Remove the ad, or choose a rule the seller can fix.',
    'rule_not_for_removal' => 'Rule :code is for something the seller can fix. Return the ad, or choose a rule for removal.',
    'reason_required' => 'Say what is wrong in a full sentence (at least 10 characters).',
    // Steps 3 and 4 of posting (K-2-06, K-2-07).
    'title_length' => 'Write a title of :min to :max characters.',
    'description_length' => 'Write a description of :min to :max characters.',
    'no_contact_in_text' => 'Remove phone numbers, email addresses and links: buyers reach you by chat and the numbers you choose below.',
    'price_required' => 'Enter the price.',
    'price_unreadable' => 'Write the price as a number, such as 4850000 or 48.5 lakhs.',
    'price_unusual' => 'This price is unusual here (usually :min to :max). Check it, then confirm it is right.',
    'district_unknown' => 'Choose a district from the list.',
    'city_unknown' => 'Choose a town from the list.',
    'phone_not_verified' => 'This number is not one of your verified numbers. Add it first.',
    'whatsapp_needs_phone' => 'Choose a number for WhatsApp.',
    // Step 2 of posting, the photos (K-2-03).
    'photos_full' => 'This ad has the most photos it can have (:max). Remove one to add another.',
    'photo_type' => 'Choose a photo: JPEG, PNG or WebP.',
    'photo_too_large' => 'This photo is larger than :max MB. Choose a smaller one.',
    'upload_missing' => 'The photo did not arrive. Try again.',
    'upload_closed' => 'This upload has ended. Add the photo again.',
    'photo_unknown' => 'This photo is not one of the photos of this ad.',
    // Step 5, posting (K-2-08, K-2-16).
    'draft_incomplete' => 'Finish every step before posting.',
    'missing_photos' => 'Add the photos this ad needs.',
    'missing_details' => 'Fill in the details.',
    'missing_place' => 'Add the place and how buyers reach you.',
    'photos_processing' => 'Wait a moment: a photo is still being checked.',
    'duplicate_ad' => 'This repeats your ad “:title”, which is still on Marketeka. Post each item once.',
    // The ad page (K-2-12).
    'ad_gone' => 'This ad is no longer on Marketeka.',
    // My ads (K-2-14).
    'edit_not_allowed' => 'This ad cannot be changed now: it is in review, sold, ended or removed.',
    // A business team's tools (K-5-05).
    'price_not_changeable' => 'Only an ad on the site or paused can get a new price here.',
    // Reserved, automatic renewal and posting later (K-5-07).
    'flag_not_switchable_reserved' => 'Only an ad on the site or paused can be marked reserved.',
    'flag_not_switchable_auto_renew' => 'Only a business\'s ad, on the site or paused, can run again by itself.',
    'schedule_incomplete' => 'Finish every step before choosing when to post.',
    'schedule_new_only' => 'Only a new ad can be posted later; a change is sent at once.',
    'schedule_time' => 'Choose a time from :min minutes to :days days from now.',
    'schedule_failed' => 'This ad could not be sent at the time you chose. Open it, check it and post it.',
];
