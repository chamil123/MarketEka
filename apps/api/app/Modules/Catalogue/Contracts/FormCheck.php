<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Contracts;

/**
 * The result of checking an ad's field values against its category's form.
 *
 * `values` holds the clean values of the fields that are shown and valid, in the stored form
 * (numbers as numbers, choices as option values, multi-unit numbers as {value, unit, base}).
 * `errors` holds one message per field, in the language asked for.
 */
final readonly class FormCheck
{
    /**
     * @param  array<string, mixed>  $values
     * @param  array<string, string>  $errors  field key => message
     * @param  array<string, string>  $codes  field key => error code (required, too_large, ...)
     * @param  list<string>  $visible  keys of the fields shown for these values
     * @param  list<string>  $required  keys of the fields required for this ad type and these values
     */
    public function __construct(
        public array $values,
        public array $errors,
        public array $codes,
        public array $visible,
        public array $required,
    ) {}

    public function passes(): bool
    {
        return $this->errors === [];
    }
}
