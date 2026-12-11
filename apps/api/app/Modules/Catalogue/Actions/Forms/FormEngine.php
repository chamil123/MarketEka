<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Actions\Forms;

use App\Modules\Catalogue\Contracts\AdType;
use App\Modules\Catalogue\Contracts\AttributeRules;
use App\Modules\Catalogue\Contracts\AttributeType;
use App\Modules\Catalogue\Contracts\CategoryForm;
use App\Modules\Catalogue\Contracts\FieldDefinition;
use App\Modules\Catalogue\Contracts\FieldFilter;
use App\Modules\Catalogue\Contracts\FormCheck;
use App\Modules\Catalogue\Contracts\Markets;
use App\Shared\I18n\Locale;
use App\Shared\I18n\Text;
use Carbon\CarbonImmutable;

/**
 * The validation engine (K-1-21). See AttributeRules for what each method promises; the stored
 * form of each type is:
 *
 *   select, dependent_select   the option's value ("toyota_axio")
 *   multiselect                 the values, in the form's order (["ac", "power_steering"])
 *   integer, year               an integer;   decimal  a number (up to 3 decimals)
 *   with several units          {value, unit, base}: base is in the first unit (land: perches)
 *   boolean                     true or false;   text  normalised text (Text::normalize)
 *   date                        "Y-m-d";   location  {lat, lng}, 6 decimals
 *
 * Numbers may be typed with spaces and commas in any grouping ("1,50,000").
 */
final class FormEngine implements AttributeRules
{
    private const int TEXT_MAX = 100;

    private const int DECIMALS = 3;

    private const int FILTER_VALUES_MAX = 50;

    public function __construct(
        private readonly FormDefinitions $definitions,
        private readonly Markets $markets,
    ) {}

    public function form(string $slug): ?CategoryForm
    {
        return $this->definitions->bySlug($slug);
    }

    public function formOf(int $categoryId): ?CategoryForm
    {
        return $this->definitions->byId($categoryId);
    }

    public function check(CategoryForm $form, AdType $adType, array $values, ?Locale $locale = null): FormCheck
    {
        $locale ??= Locale::current();
        /** @var array<string, mixed> $clean */
        $clean = [];
        /** @var array<string, array{0: string, 1: array<string, string|int|float>}> $errors */
        $errors = [];

        foreach ($values as $key => $raw) {
            $key = (string) $key;
            $field = $form->field($key);
            if ($field === null) {
                $errors[$key] = ['unknown', []];

                continue;
            }
            if (self::isEmpty($raw)) {
                continue;
            }
            [$value, $error] = $this->normalize($field, $raw);
            if ($error !== null) {
                $errors[$key] = $error;
            } elseif (! self::isEmpty($value)) {
                $clean[$key] = $value;
            }
        }

        // Hidden fields (visible_when not met) are ignored: their values are dropped, never an error.
        $visible = [];
        foreach ($form->fields as $field) {
            if ($field->visibleWhen === null || self::holds($field->visibleWhen, $clean)) {
                $visible[] = $field->key;
            } else {
                unset($clean[$field->key], $errors[$field->key]);
            }
        }

        // A dependent choice must belong to the chosen parent (a model of the chosen brand, 07 §5).
        foreach ($form->fields as $field) {
            if ($field->dependsOn !== null && isset($clean[$field->key])) {
                $parent = $clean[$field->dependsOn] ?? null;
                if ($field->option((string) $clean[$field->key])?->parent !== $parent) {
                    $errors[$field->key] = ['wrong_parent', ['parent' => $form->field($field->dependsOn)?->label($locale) ?? $field->dependsOn]];
                    unset($clean[$field->key]);
                }
            }
        }

        $required = [];
        foreach ($form->fields as $field) {
            $needed = in_array($field->key, $visible, true)
                && in_array($adType, $field->requiredFor, true)
                && ! ($field->requiredUnless !== null && self::holds($field->requiredUnless, $clean));
            if ($needed) {
                $required[] = $field->key;
                if (! array_key_exists($field->key, $clean) && ! isset($errors[$field->key])) {
                    $errors[$field->key] = [$field->hasOptions() ? 'choose' : 'required', []];
                }
            }
        }

        $ordered = [];
        foreach ($form->fields as $field) {
            if (array_key_exists($field->key, $clean)) {
                $ordered[$field->key] = $clean[$field->key];
            }
        }

        // in the form's order, then anything the form does not have
        $order = array_flip(array_map(static fn (FieldDefinition $f): string => $f->key, $form->fields));
        uksort($errors, static fn (string $a, string $b): int => ($order[$a] ?? PHP_INT_MAX) <=> ($order[$b] ?? PHP_INT_MAX) ?: strcmp($a, $b));

        $messages = [];
        $codes = [];
        foreach ($errors as $key => [$code, $params]) {
            $label = $form->field($key)?->label($locale) ?? $key;
            $messages[$key] = (string) __("catalogue::values.{$code}", ['field' => $label, ...array_map('strval', $params)], $locale->value);
            $codes[$key] = $code;
        }

        return new FormCheck($ordered, $messages, $codes, $visible, $required);
    }

    public function filters(CategoryForm $form, array $query): array
    {
        $filters = [];
        $chosen = [];

        foreach ($form->fields as $field) {
            if (! $field->filterable) {
                continue;
            }
            $key = $field->key;

            switch ($field->type) {
                case AttributeType::Select:
                case AttributeType::DependentSelect:
                case AttributeType::Multiselect:
                    $parents = $field->dependsOn === null ? null : ($chosen[$field->dependsOn] ?? null);
                    $values = [];
                    foreach (self::list($query[$key] ?? null) as $value) {
                        $option = $field->option($value);
                        if ($option !== null && ($parents === null || in_array((string) $option->parent, $parents, true)) && ! in_array($value, $values, true)) {
                            $values[] = $value;
                        }
                    }
                    if ($values !== []) {
                        $chosen[$key] = $values;
                        $filters[] = new FieldFilter($key, $field->type === AttributeType::Multiselect ? 'all' : 'in', $values);
                    }
                    break;

                case AttributeType::Integer:
                case AttributeType::Decimal:
                case AttributeType::Year:
                    $unitKey = $query["{$key}_unit"] ?? null;
                    $unit = is_string($unitKey) ? $field->unit($unitKey) : null;
                    $factor = $unit->factor ?? 1;
                    $min = self::filterNumber($query["{$key}_min"] ?? null, $factor);
                    $max = self::filterNumber($query["{$key}_max"] ?? null, $factor);
                    if ($min !== null && $max !== null && $min > $max) {
                        [$min, $max] = [$max, $min];
                    }
                    if ($min !== null || $max !== null) {
                        // The first unit is the stored one: naming it changes nothing.
                        $typed = $unit !== null && $unit->key !== ($field->units[0]->key ?? null) ? $unit->key : null;
                        $filters[] = new FieldFilter($key, 'range', min: $min, max: $max, unit: $typed);
                    }
                    break;

                case AttributeType::Boolean:
                    if (self::yesNo($query[$key] ?? null) === true) {
                        $filters[] = new FieldFilter($key, 'is');
                    }
                    break;

                default:
                    // text, date and map points are not filtered on (07 §2.2)
            }
        }

        return $filters;
    }

    /**
     * @return array{0: mixed, 1: array{0: string, 1: array<string, string|int|float>}|null}
     */
    private function normalize(FieldDefinition $field, mixed $raw): array
    {
        return match ($field->type) {
            AttributeType::Select, AttributeType::DependentSelect => (is_string($raw) || is_int($raw)) && $field->option((string) $raw) !== null
                ? [(string) $raw, null]
                : [null, ['not_an_option', []]],
            AttributeType::Multiselect => self::choices($field, $raw),
            AttributeType::Integer => $this->number($field, $raw, whole: true),
            AttributeType::Decimal => $this->number($field, $raw, whole: false),
            AttributeType::Year => $this->number($field, $raw, whole: true, year: true),
            AttributeType::Boolean => ($bool = self::yesNo($raw)) === null ? [null, ['not_yes_no', []]] : [$bool, null],
            AttributeType::Text => self::text($field, $raw),
            AttributeType::Date => self::date($raw),
            AttributeType::Location => self::point($raw),
        };
    }

    /**
     * @return array{0: mixed, 1: array{0: string, 1: array<string, string|int|float>}|null}
     */
    private static function choices(FieldDefinition $field, mixed $raw): array
    {
        $given = self::list($raw);
        if (! is_array($raw) && ! is_string($raw)) {
            return [null, ['not_an_option', []]];
        }
        foreach ($given as $value) {
            if ($field->option($value) === null) {
                return [null, ['not_an_option', []]];
            }
        }
        // in the form's order, each once
        $ordered = array_values(array_filter(array_map(static fn ($o) => $o->value, $field->options), static fn (string $v): bool => in_array($v, $given, true)));

        return [$ordered, null];
    }

    /**
     * @return array{0: mixed, 1: array{0: string, 1: array<string, string|int|float>}|null}
     */
    private function number(FieldDefinition $field, mixed $raw, bool $whole, bool $year = false): array
    {
        $several = count($field->units) > 1;
        $unit = $field->units[0] ?? null;
        $amount = $raw;

        if (is_array($raw)) {
            $amount = $raw['value'] ?? null;
            if ($several && isset($raw['unit'])) {
                $unit = is_string($raw['unit']) ? $field->unit($raw['unit']) : null;
                if ($unit === null) {
                    return [null, ['bad_unit', []]];
                }
            }
        }

        $number = self::parseNumber($amount);
        if ($number === null) {
            return [null, ['not_a_number', []]];
        }
        if ($whole && $number != floor($number)) {
            return [null, ['not_whole', []]];
        }
        $number = $whole ? (int) $number : self::tidy(round($number, self::DECIMALS));
        if ($year && ($number < 1000 || $number > 9999)) {
            return [null, ['not_a_year', []]];
        }

        $base = self::tidy($number * ($unit === null ? 1 : $unit->factor));
        $min = $this->limit($field->validation['min'] ?? ($year ? 1900 : null));
        $max = $this->limit($field->validation['max'] ?? ($year ? 'current_year+1' : null));
        if ($min !== null && $base < $min) {
            return [null, ['too_small', ['min' => self::show($min)]]];
        }
        if ($max !== null && $base > $max) {
            return [null, ['too_large', ['max' => self::show($max)]]];
        }

        return [$several ? ['value' => $number, 'unit' => $unit?->key, 'base' => $base] : $number, null];
    }

    /**
     * @return array{0: mixed, 1: array{0: string, 1: array<string, string|int|float>}|null}
     */
    private static function text(FieldDefinition $field, mixed $raw): array
    {
        if (! is_string($raw) && ! is_int($raw)) {
            return [null, ['not_text', []]];
        }
        $text = Text::normalize((string) $raw, singleLine: true);
        $max = (int) ($field->validation['max'] ?? self::TEXT_MAX);
        if (Text::length($text) > $max) {
            return [null, ['too_long', ['max' => $max]]];
        }
        $pattern = $field->validation['pattern'] ?? null;
        if (is_string($pattern) && $pattern !== '' && $text !== '' && @preg_match('/'.str_replace('/', '\/', $pattern).'/u', $text) !== 1) {
            return [null, ['bad_format', []]];
        }

        return [$text, null];
    }

    /**
     * @return array{0: mixed, 1: array{0: string, 1: array<string, string|int|float>}|null}
     */
    private static function date(mixed $raw): array
    {
        if (is_string($raw) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw) === 1) {
            $date = CarbonImmutable::createFromFormat('!Y-m-d', $raw);
            if ($date !== null && $date->format('Y-m-d') === $raw) {
                return [$raw, null];
            }
        }

        return [null, ['not_a_date', []]];
    }

    /**
     * @return array{0: mixed, 1: array{0: string, 1: array<string, string|int|float>}|null}
     */
    private static function point(mixed $raw): array
    {
        $lat = is_array($raw) ? self::parseNumber($raw['lat'] ?? null) : null;
        $lng = is_array($raw) ? self::parseNumber($raw['lng'] ?? null) : null;
        if ($lat === null || $lng === null || abs($lat) > 90 || abs($lng) > 180) {
            return [null, ['not_a_point', []]];
        }

        return [['lat' => round($lat, 6), 'lng' => round($lng, 6)], null];
    }

    /** A limit as a number; "current_year", "current_year+1", "current_year-5" in the market's time zone. */
    private function limit(int|float|string|null $limit): int|float|null
    {
        if ($limit === null || is_int($limit) || is_float($limit)) {
            return $limit;
        }
        if (is_numeric($limit)) {
            return $limit + 0;
        }
        if (preg_match('/^current_year([+-]\d+)?$/', $limit, $m) === 1) {
            return CarbonImmutable::now($this->markets->default()->timezone)->year + (int) ($m[1] ?? 0);
        }

        return null;
    }

    private static function parseNumber(mixed $raw): ?float
    {
        if (is_int($raw) || is_float($raw)) {
            return is_finite((float) $raw) ? (float) $raw : null;
        }
        if (! is_string($raw)) {
            return null;
        }
        // Spaces, thin spaces and commas in any grouping: "1,50,000", "1 500 000".
        $digits = preg_replace('/[\s\x{2009}\x{202F},]/u', '', $raw) ?? '';

        return preg_match('/^-?\d+(\.\d+)?$/', $digits) === 1 ? (float) $digits : null;
    }

    private static function filterNumber(mixed $raw, int|float $factor): int|float|null
    {
        $number = self::parseNumber($raw);

        return $number === null ? null : self::tidy($number * $factor);
    }

    /** Whole numbers as integers, others as floats. */
    private static function tidy(int|float $number): int|float
    {
        return is_float($number) && $number == floor($number) && abs($number) < PHP_INT_MAX ? (int) $number : $number;
    }

    /** A limit as people read it: 1,500,000 and 0.5, but a year as 2027. */
    private static function show(int|float $number): string
    {
        if (is_int($number)) {
            return abs($number) < 10_000 ? (string) $number : number_format($number);
        }

        return rtrim(rtrim(number_format($number, self::DECIMALS), '0'), '.');
    }

    private static function yesNo(mixed $raw): ?bool
    {
        if (is_bool($raw)) {
            return $raw;
        }
        $text = is_int($raw) ? (string) $raw : (is_string($raw) ? strtolower(trim($raw)) : null);

        return match ($text) {
            '1', 'true', 'yes', 'on' => true,
            '0', 'false', 'no', 'off' => false,
            default => null,
        };
    }

    /**
     * @return list<string>
     */
    private static function list(mixed $raw): array
    {
        $items = is_string($raw) ? explode(',', $raw) : (is_array($raw) ? $raw : []);
        $list = [];
        foreach ($items as $item) {
            if ((is_string($item) || is_int($item)) && ($text = trim((string) $item)) !== '' && ! in_array($text, $list, true)) {
                $list[] = $text;
            }
        }

        return array_slice($list, 0, self::FILTER_VALUES_MAX);
    }

    private static function isEmpty(mixed $value): bool
    {
        return $value === null || (is_string($value) && trim($value) === '') || $value === [];
    }

    /**
     * Whether every condition holds: each named field has one of the listed values (for a
     * multi-select, at least one of them; for yes/no, "true" or "false").
     *
     * @param  array<string, list<string>>  $conditions
     * @param  array<string, mixed>  $values
     */
    private static function holds(array $conditions, array $values): bool
    {
        foreach ($conditions as $key => $accepted) {
            $value = $values[$key] ?? null;
            $given = match (true) {
                is_bool($value) => [$value ? 'true' : 'false'],
                is_array($value) && array_is_list($value) => array_map('strval', $value),
                is_string($value), is_int($value) => [(string) $value],
                default => [],
            };
            if (array_intersect($given, $accepted) === []) {
                return false;
            }
        }

        return true;
    }
}
