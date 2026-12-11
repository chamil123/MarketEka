<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Contracts;

use App\Shared\I18n\Locale;

/**
 * A unit a seller may enter a number in. Values are stored and compared in the field's first unit;
 * `factor` converts this unit into it (1 acre = 160 perches).
 */
final readonly class FieldUnit
{
    /**
     * @param  array<string, string>  $labels  locale code => label
     */
    public function __construct(
        public string $key,
        public array $labels,
        public int|float $factor = 1,
    ) {}

    public function label(Locale $locale): string
    {
        return $this->labels[$locale->value] ?? $this->labels[Locale::fallback()->value] ?? $this->key;
    }
}
