<?php

declare(strict_types=1);

namespace App\Modules\Listings\Actions;

use App\Modules\Catalogue\Contracts\AttributeRules;
use App\Modules\Catalogue\Contracts\AttributeType;
use App\Modules\Catalogue\Contracts\CategoryForm;
use App\Modules\Catalogue\Contracts\FieldDefinition;
use App\Shared\I18n\Locale;

/**
 * An ad's field values as people read them, with the field's name, in one language: "Brand:
 * Toyota", "Land size: 1.5 acres", "Registered owner: Yes", in the order of the category's form.
 * Whole and decimal numbers have their digits grouped as prices are, the same in every language
 * ("85,000 km"); years are not ("2017").
 * Read from the form, so the same words appear in the wizard, the preview, the moderation
 * console and (later) the ad page.
 */
final class ValueLabels
{
    public function __construct(private readonly AttributeRules $forms) {}

    /**
     * @param  array<string, mixed>  $values  field key => value, as stored
     * @return list<array{key: string, field: string, value: mixed, label: string}>
     */
    public function of(int $categoryId, array $values, Locale $locale): array
    {
        return $this->withForm($this->forms->formOf($categoryId), $values, $locale);
    }

    /**
     * The same, with the category's form already in hand: a list of ads reads each form once
     * (a form with every model of every brand takes tens of milliseconds to read).
     *
     * @param  array<string, mixed>  $values  field key => value, as stored
     * @return list<array{key: string, field: string, value: mixed, label: string}>
     */
    public function withForm(?CategoryForm $form, array $values, Locale $locale): array
    {
        // In the form's order (the database may store an object's keys in another order: MySQL
        // sorts them), then any value the form no longer has.
        $order = array_flip(array_map(static fn (FieldDefinition $field): string => $field->key, $form->fields ?? []));
        uksort($values, static fn (string|int $a, string|int $b): int => ($order[(string) $a] ?? PHP_INT_MAX) <=> ($order[(string) $b] ?? PHP_INT_MAX) ?: strcmp((string) $a, (string) $b));

        $labels = [];
        foreach ($values as $key => $value) {
            $field = $form?->field((string) $key);
            $labels[] = [
                'key' => (string) $key,
                'field' => $field === null ? (string) $key : $field->label($locale),
                'value' => $value,
                'label' => self::label($field, $value, $locale),
            ];
        }

        return $labels;
    }

    private static function label(?FieldDefinition $field, mixed $value, Locale $locale): string
    {
        $option = static function (string $v) use ($field, $locale): string {
            foreach ($field->options ?? [] as $candidate) {
                if ($candidate->value === $v) {
                    return $candidate->label($locale);
                }
            }

            return $v;
        };

        return match (true) {
            is_bool($value) => (string) __($value ? 'listings::values.yes' : 'listings::values.no'),
            is_array($value) && array_key_exists('value', $value) => trim(self::number($field, $value['value']).' '.self::unit($field, (string) ($value['unit'] ?? ''), $locale)),
            is_array($value) && array_is_list($value) => implode(', ', array_map(static fn (mixed $v): string => $option((string) $v), $value)),
            is_scalar($value) => trim($option(self::number($field, $value)).' '.(count($field->units ?? []) === 1 ? self::unit($field, $field->units[0]->key, $locale) : '')),
            default => '',
        };
    }

    /** A whole or decimal number with its digits grouped (85,000; 1,250.5); anything else as it is. */
    private static function number(?FieldDefinition $field, mixed $value): string
    {
        $text = is_scalar($value) ? (string) $value : '';
        if (! in_array($field?->type, [AttributeType::Integer, AttributeType::Decimal], true) || ! is_numeric($text)) {
            return $text;
        }
        [$whole, $fraction] = array_pad(explode('.', ltrim($text, '+-'), 2), 2, null);

        return (str_starts_with($text, '-') ? '-' : '').number_format((int) $whole).($fraction === null ? '' : '.'.$fraction);
    }

    private static function unit(?FieldDefinition $field, string $key, Locale $locale): string
    {
        foreach ($field->units ?? [] as $unit) {
            if ($unit->key === $key) {
                return $unit->label($locale);
            }
        }

        return $key;
    }
}
