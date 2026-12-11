<?php

declare(strict_types=1);

// Written by Claude; not yet reviewed by a native Sinhala speaker.
return [
    'required' => ':attribute අවශ්‍යයි.',
    'string' => ':attribute පෙළක් විය යුතුය.',
    'email' => ':attribute වලංගු ඊමේල් ලිපිනයක් විය යුතුය.',
    'in' => 'තෝරාගත් :attribute වලංගු නැත.',
    'confirmed' => ':attribute තහවුරු කිරීම නොගැළපේ.',
    'integer' => ':attribute පූර්ණ සංඛ්‍යාවක් විය යුතුය.',
    'boolean' => ':attribute ඔව් හෝ නැත විය යුතුය.',
    'present' => ':attribute හිස් වුවත් එවිය යුතුය.',
    'array' => ':attribute ලැයිස්තුවක් විය යුතුය.',
    'distinct' => ':attribute තුළ එකම අගය දෙවරක් ඇත.',
    'regex' => ':attribute නිවැරදි ආකෘතියේ නැත.',
    'unique' => 'මෙම :attribute දැනටමත් භාවිතයේ ඇත.',
    'exists' => 'තෝරාගත් :attribute නොපවතී.',
    'numeric' => ':attribute සංඛ්‍යාවක් විය යුතුය.',
    'enum' => 'තෝරාගත් :attribute වලංගු නැත.',
    'prohibited' => ':attribute මෙහි අදාළ නොවේ.',
    'required_with' => ':values ලබා දී ඇති විට :attribute අවශ්‍යයි.',
    'between' => [
        'numeric' => ':attribute :min සහ :max අතර විය යුතුය.',
    ],
    'gte' => [
        'numeric' => ':attribute අවම වශයෙන් :value විය යුතුය.',
    ],
    'max' => [
        'array' => ':attribute තුළ අයිතම :max කට වඩා නොතිබිය යුතුය.',
        'string' => ':attribute අක්ෂර :max කට වඩා දිගු නොවිය යුතුය.',
        'numeric' => ':attribute :max ට වඩා වැඩි නොවිය යුතුය.',
    ],
    'min' => [
        'array' => ':attribute තුළ අවම වශයෙන් අයිතම :min ක් තිබිය යුතුය.',
        'string' => ':attribute අවම වශයෙන් අක්ෂර :min ක් විය යුතුය.',
        'numeric' => ':attribute අවම වශයෙන් :min විය යුතුය.',
    ],

    'attributes' => [
        'name' => 'නම',
        'email' => 'ඊමේල්',
        'password' => 'මුරපදය',
        'code' => 'කේතය',
        'reason' => 'හේතුව',
        'locale' => 'භාෂාව',
    ],
];
