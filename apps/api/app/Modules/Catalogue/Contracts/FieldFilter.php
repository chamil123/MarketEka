<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Contracts;

/**
 * One condition of a search, read from a results page's query string (07 §1: filters are
 * generated from the same definitions as the form).
 *
 *   in     the value is one of `values` (select fields)
 *   all    the value contains every one of `values` (multi-select: "has A/C and power steering")
 *   range  the number is between `min` and `max`, either open, in the field's stored unit
 *   is     the yes/no field is yes
 *
 * A range typed in another of the field's units (`land_size_unit=acre`) is already converted to
 * the stored unit; `unit` keeps the one typed, so the page can show the bounds in it again.
 */
final readonly class FieldFilter
{
    /**
     * @param  list<string>  $values
     */
    public function __construct(
        public string $key,
        public string $kind,
        public array $values = [],
        public int|float|null $min = null,
        public int|float|null $max = null,
        public ?string $unit = null,
    ) {}
}
