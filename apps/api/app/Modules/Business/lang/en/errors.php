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
];
