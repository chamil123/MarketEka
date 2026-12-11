<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Contracts;

use App\Shared\I18n\Locale;

/**
 * One choice of a select field (07 §2.2). `parent` is the value, in the field this one depends on,
 * that it belongs to (a model's brand).
 */
final readonly class FieldOption
{
    /**
     * @param  array<string, string>  $labels  locale code => label
     */
    public function __construct(
        public string $value,
        public array $labels,
        public ?string $parent = null,
    ) {}

    public function label(Locale $locale): string
    {
        return $this->labels[$locale->value] ?? $this->labels[Locale::fallback()->value] ?? $this->value;
    }
}
