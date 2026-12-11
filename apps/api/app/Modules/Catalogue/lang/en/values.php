<?php

declare(strict_types=1);

// Messages of the validation engine (Actions/Forms/FormEngine) for an ad's field values.
// :field is the field's label in the same language.
return [
    'unknown' => 'This form has no field :field.',
    'required' => ':field is required.',
    'choose' => ':field is required: choose one from the list.',
    'not_an_option' => ':field: choose one from the list.',
    'wrong_parent' => ':field does not belong to the chosen :parent.',
    'not_a_number' => ':field must be a number.',
    'not_whole' => ':field must be a whole number.',
    'too_small' => ':field must be at least :min.',
    'too_large' => ':field must be at most :max.',
    'bad_unit' => ':field is in a unit this form does not offer.',
    'not_a_year' => ':field must be a year, such as 2018.',
    'not_yes_no' => ':field must be yes or no.',
    'not_text' => ':field must be text.',
    'too_long' => ':field must be at most :max characters.',
    'bad_format' => ':field is not in the right format.',
    'not_a_date' => ':field must be a date.',
    'not_a_point' => ':field must be a point on the map.',
];
