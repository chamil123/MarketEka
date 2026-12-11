<?php

declare(strict_types=1);

// The validation messages Marketeka uses, in en, si and ta. Laravel's own English file still
// covers every other rule; add a rule here (in all three languages) before using it in a form.
return [
    'required' => 'The :attribute field is required.',
    'string' => 'The :attribute field must be text.',
    'email' => 'The :attribute field must be a valid email address.',
    'in' => 'The selected :attribute is not valid.',
    'confirmed' => 'The :attribute confirmation does not match.',
    'integer' => 'The :attribute field must be a whole number.',
    'boolean' => 'The :attribute field must be yes or no.',
    'present' => 'The :attribute field must be sent, even if empty.',
    'array' => 'The :attribute field must be a list.',
    'distinct' => 'The :attribute field has a duplicate value.',
    'regex' => 'The :attribute field is not in the right format.',
    'unique' => 'This :attribute is already used.',
    'exists' => 'The selected :attribute does not exist.',
    'numeric' => 'The :attribute field must be a number.',
    'enum' => 'The selected :attribute is not valid.',
    'prohibited' => 'The :attribute field does not apply here.',
    'required_with' => 'The :attribute field is required when :values is given.',
    'between' => [
        'numeric' => 'The :attribute field must be between :min and :max.',
    ],
    'gte' => [
        'numeric' => 'The :attribute field must be at least :value.',
    ],
    'max' => [
        'array' => 'The :attribute field must not have more than :max items.',
        'string' => 'The :attribute field must not be longer than :max characters.',
        'numeric' => 'The :attribute field must not be greater than :max.',
    ],
    'min' => [
        'array' => 'The :attribute field must have at least :min items.',
        'string' => 'The :attribute field must be at least :min characters.',
        'numeric' => 'The :attribute field must be at least :min.',
    ],

    'attributes' => [
        'name' => 'name',
        'email' => 'email',
        'password' => 'password',
        'code' => 'code',
        'reason' => 'reason',
        'locale' => 'language',
    ],
];
