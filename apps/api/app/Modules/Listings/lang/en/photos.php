<?php

declare(strict_types=1);

// Why an ad photo was not kept (K-2-03), shown to the seller beside it.
return [
    'not_an_image' => 'This file is not a photo. Choose a JPEG, PNG or WebP photo.',
    'too_large' => 'This photo is too large. Choose a smaller one, or take it again.',
    'too_small' => 'This photo is too small to show the item. Choose a larger one.',
    'unreadable' => 'This photo could not be read. Try another one.',
    'missing' => 'The photo did not arrive. Add it again.',
    // What would make a photo better (K-7-05). Advice only: the photo is kept either way.
    'advice' => [
        'dark' => 'This photo looks dark. If you can, take it again in daylight or with the lights on. You can also keep it.',
        'blurry' => 'This photo looks blurred. If you can, hold the phone still and take it again. You can also keep it.',
    ],
];
