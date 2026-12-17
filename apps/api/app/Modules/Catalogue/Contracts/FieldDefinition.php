<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Contracts;

use App\Shared\I18n\Locale;

/**
 * One field of a category's posting form, as data (07 §2.3): everything the form, the filters,
 * the ad page and the validation need. The same definition drives all of them (07 §7).
 */
final readonly class FieldDefinition
{
    /**
     * @param  array<string, string>  $labels  locale code => label
     * @param  array<string, string>|null  $help  locale code => help text
     * @param  list<FieldUnit>  $units  the first is the unit values are stored in
     * @param  array<string, int|float|string>  $validation  min, max ("current_year+1" for years), pattern (text)
     * @param  list<AdType>  $requiredFor
     * @param  array<string, list<string>>|null  $requiredUnless  not required when another field has one of these values
     * @param  array<string, list<string>>|null  $visibleWhen  shown only when another field has one of these values
     * @param  list<FieldOption>  $options
     * @param  string|null  $visionPrompt  the photo reader's English sentence, "{}" for the option's name
     *                                     (a dependent field's: "<parent> <option>"); null: never read from photos (D29)
     */
    public function __construct(
        public string $key,
        public AttributeType $type,
        public array $labels,
        public ?array $help,
        public string $group,
        public array $units,
        public array $validation,
        public array $requiredFor,
        public ?array $requiredUnless,
        public ?array $visibleWhen,
        public ?string $dependsOn,
        public bool $filterable,
        public bool $onCard,
        public bool $private,
        public array $options,
        public ?string $visionPrompt = null,
    ) {}

    public function label(Locale $locale): string
    {
        return $this->labels[$locale->value] ?? $this->labels[Locale::fallback()->value] ?? $this->key;
    }

    public function helpText(Locale $locale): ?string
    {
        return $this->help === null ? null : ($this->help[$locale->value] ?? $this->help[Locale::fallback()->value] ?? null);
    }

    public function hasOptions(): bool
    {
        return in_array($this->type, [AttributeType::Select, AttributeType::Multiselect, AttributeType::DependentSelect], true);
    }

    public function option(string $value): ?FieldOption
    {
        foreach ($this->options as $option) {
            if ($option->value === $value) {
                return $option;
            }
        }

        return null;
    }

    public function unit(string $key): ?FieldUnit
    {
        foreach ($this->units as $unit) {
            if ($unit->key === $key) {
                return $unit;
            }
        }

        return null;
    }
}
