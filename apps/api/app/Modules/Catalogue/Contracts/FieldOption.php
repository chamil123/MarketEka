<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Contracts;

use App\Shared\I18n\Locale;

/**
 * One choice of a select field (07 §2.2). `parent` is the value, in the field this one depends on,
 * that it belongs to (a model's brand). `implies`: values that follow from this choice, suggested
 * with it and never over a value the seller gave (D29: every Toyota Aqua is a hybrid).
 */
final readonly class FieldOption
{
    /**
     * @param  array<string, string>  $labels  locale code => label
     * @param  array<string, string>|null  $implies  field key => option value
     */
    public function __construct(
        public string $value,
        public array $labels,
        public ?string $parent = null,
        public ?array $implies = null,
    ) {}

    public function label(Locale $locale): string
    {
        return $this->labels[$locale->value] ?? $this->labels[Locale::fallback()->value] ?? $this->value;
    }
}
