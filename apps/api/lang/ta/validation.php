<?php

declare(strict_types=1);

// Written by Claude; not yet reviewed by a native Tamil speaker.
return [
    'required' => ':attribute தேவை.',
    'string' => ':attribute உரையாக இருக்க வேண்டும்.',
    'email' => ':attribute சரியான மின்னஞ்சல் முகவரியாக இருக்க வேண்டும்.',
    'in' => 'தேர்ந்தெடுத்த :attribute செல்லாது.',
    'confirmed' => ':attribute உறுதிப்படுத்தல் பொருந்தவில்லை.',
    'integer' => ':attribute முழு எண்ணாக இருக்க வேண்டும்.',
    'boolean' => ':attribute ஆம் அல்லது இல்லை என இருக்க வேண்டும்.',
    'present' => ':attribute காலியாக இருந்தாலும் அனுப்பப்பட வேண்டும்.',
    'array' => ':attribute ஒரு பட்டியலாக இருக்க வேண்டும்.',
    'distinct' => ':attribute இல் ஒரே மதிப்பு இருமுறை உள்ளது.',
    'regex' => ':attribute சரியான வடிவத்தில் இல்லை.',
    'unique' => 'இந்த :attribute ஏற்கனவே பயன்பாட்டில் உள்ளது.',
    'exists' => 'தேர்ந்தெடுத்த :attribute இல்லை.',
    'numeric' => ':attribute ஒரு எண்ணாக இருக்க வேண்டும்.',
    'enum' => 'தேர்ந்தெடுத்த :attribute செல்லாது.',
    'prohibited' => ':attribute இங்கு பொருந்தாது.',
    'required_with' => ':values கொடுக்கப்பட்டால் :attribute தேவை.',
    'between' => [
        'numeric' => ':attribute :min மற்றும் :max இடையே இருக்க வேண்டும்.',
    ],
    'gte' => [
        'numeric' => ':attribute குறைந்தது :value ஆக இருக்க வேண்டும்.',
    ],
    'max' => [
        'array' => ':attribute இல் :max உருப்படிகளுக்கு மேல் இருக்கக்கூடாது.',
        'string' => ':attribute :max எழுத்துகளுக்கு மேல் இருக்கக்கூடாது.',
        'numeric' => ':attribute :max ஐ விட அதிகமாக இருக்கக்கூடாது.',
    ],
    'min' => [
        'array' => ':attribute இல் குறைந்தது :min உருப்படிகள் இருக்க வேண்டும்.',
        'string' => ':attribute குறைந்தது :min எழுத்துகள் இருக்க வேண்டும்.',
        'numeric' => ':attribute குறைந்தது :min ஆக இருக்க வேண்டும்.',
    ],

    'attributes' => [
        'name' => 'பெயர்',
        'email' => 'மின்னஞ்சல்',
        'password' => 'கடவுச்சொல்',
        'code' => 'குறியீடு',
        'reason' => 'காரணம்',
        'locale' => 'மொழி',
    ],
];
