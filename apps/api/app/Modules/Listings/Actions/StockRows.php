<?php

declare(strict_types=1);

namespace App\Modules\Listings\Actions;

use App\Modules\Catalogue\Contracts\AdType;
use App\Modules\Catalogue\Contracts\AttributeRules;
use App\Modules\Catalogue\Contracts\AttributeType;
use App\Modules\Catalogue\Contracts\Categories;
use App\Modules\Catalogue\Contracts\CategoryForm;
use App\Modules\Catalogue\Contracts\FieldDefinition;
use App\Modules\Catalogue\Contracts\FieldOption;
use App\Modules\Catalogue\Contracts\FieldUnit;
use App\Modules\Catalogue\Contracts\LocationLevel;
use App\Modules\Catalogue\Contracts\Place;
use App\Modules\Catalogue\Contracts\Places;
use App\Modules\Identity\Contracts\Members;
use App\Modules\Listings\Contracts\BulkColumn;
use App\Modules\Listings\Contracts\BulkDraftOutcome;
use App\Modules\Listings\Contracts\BulkDrafts;
use App\Modules\Listings\Models\ListingDraft;
use App\Shared\Http\ApiException;
use App\Shared\I18n\Locale;
use App\Shared\I18n\Text;
use Illuminate\Validation\ValidationException;

/**
 * Rows of a business's stock file, made into drafts (K-5-06, LST-12; see BulkDrafts).
 *
 * A cell is text. Before the wizard's own check (DraftSteps::checkDetails) reads the row, a choice
 * written by its name in any language becomes its value, "yes" and "no" are read in three
 * languages, and a number may carry its unit ("2 acres"). Anything not understood goes to the
 * check as written, which then says what is wrong with it, as it does in the form.
 *
 * A draft made here is at the photo step, with the member's verified numbers as its contact and
 * WhatsApp off [A]: the member changes that in the wizard, where the photos are added.
 */
final readonly class StockRows implements BulkDrafts
{
    /** The columns every file has, before the category's own fields. */
    private const array FIXED = ['title', 'description', 'price', 'price_confirmed', 'negotiable', 'district', 'city'];

    /** A guide lists this many of a column's choices; the rest are counted. */
    private const int CHOICES_SHOWN = 30;

    private const array YES = ['yes', 'y', 'true', '1', 'ඔව්', 'ஆம்'];

    private const array NO = ['no', 'n', 'false', '0', 'නැත', 'නැහැ', 'இல்லை'];

    public function __construct(
        private Posting $posting,
        private DraftSteps $steps,
        private AttributeRules $forms,
        private Categories $categories,
        private Places $places,
        private Members $members,
    ) {}

    public function mayPost(int $memberId, string $categorySlug, AdType $adType): void
    {
        $this->posting->quote($memberId, $categorySlug, $adType);
    }

    public function columns(string $categorySlug, AdType $adType, Locale $locale): array
    {
        $form = $this->form($categorySlug);
        $rules = $this->categories->posting($categorySlug);
        $priceRequired = ($rules->priceRequired ?? true) && $adType !== AdType::Wanted;

        $columns = [];
        foreach (self::FIXED as $key) {
            $columns[] = new BulkColumn(
                key: $key,
                label: (string) __("listings::import.columns.{$key}", [], $locale->value),
                required: match ($key) {
                    'price' => $priceRequired,
                    'price_confirmed', 'negotiable' => false,
                    default => true,
                },
                kind: match ($key) {
                    'price' => 'price',
                    'price_confirmed', 'negotiable' => 'yes_no',
                    'district', 'city' => 'place',
                    default => 'text',
                },
            );
        }
        foreach ($form->fields as $field) {
            if (! self::importable($field)) {
                continue;
            }
            $names = array_map(static fn (FieldOption $option): string => $option->label($locale), $field->options);
            $columns[] = new BulkColumn(
                key: $field->key,
                label: $field->label($locale),
                required: in_array($adType, $field->requiredFor, true) && $field->requiredUnless === null && $field->visibleWhen === null,
                kind: match ($field->type) {
                    AttributeType::Select, AttributeType::DependentSelect => 'choice',
                    AttributeType::Multiselect => 'choices',
                    AttributeType::Integer, AttributeType::Decimal => 'number',
                    AttributeType::Year => 'year',
                    AttributeType::Boolean => 'yes_no',
                    AttributeType::Date => 'date',
                    default => 'text',
                },
                choices: array_slice($names, 0, self::CHOICES_SHOWN),
                moreChoices: max(0, count($names) - self::CHOICES_SHOWN),
                units: array_map(static fn (FieldUnit $unit): string => $unit->label($locale), $field->units),
            );
        }

        return $columns;
    }

    public function headings(string $categorySlug, AdType $adType, array $headings): array
    {
        $form = $this->form($categorySlug);
        $known = [];
        foreach (self::FIXED as $key) {
            $known[self::fold($key)] = $key;
            foreach (Locale::cases() as $locale) {
                $known[self::fold((string) __("listings::import.columns.{$key}", [], $locale->value))] ??= $key;
            }
        }
        // A field's key first, so a field named like another's label is never taken for it.
        foreach ($form->fields as $field) {
            if (self::importable($field)) {
                $known[self::fold($field->key)] ??= $field->key;
            }
        }
        foreach ($form->fields as $field) {
            if (self::importable($field)) {
                foreach ($field->labels as $label) {
                    $known[self::fold($label)] ??= $field->key;
                }
            }
        }

        // A heading may carry a mark that it is required: "Title *".
        return array_map(static fn (string $heading): ?string => $known[self::fold(rtrim($heading, " *\t"))] ?? null, $headings);
    }

    public function check(int $memberId, string $categorySlug, AdType $adType, array $cells, Locale $locale): BulkDraftOutcome
    {
        return $this->read($memberId, $categorySlug, $adType, $cells, $locale, save: false);
    }

    public function create(int $memberId, string $categorySlug, AdType $adType, array $cells, Locale $locale): BulkDraftOutcome
    {
        return $this->read($memberId, $categorySlug, $adType, $cells, $locale, save: true);
    }

    /**
     * @param  array<string, string>  $cells
     */
    private function read(int $memberId, string $categorySlug, AdType $adType, array $cells, Locale $locale, bool $save): BulkDraftOutcome
    {
        $form = $this->form($categorySlug);
        $errors = [];

        $values = [];
        foreach ($form->fields as $field) {
            $cell = trim((string) ($cells[$field->key] ?? ''));
            if ($cell !== '' && self::importable($field)) {
                $values[$field->key] = self::value($field, $cell, $values);
            }
        }

        $payload = null;
        try {
            $payload = $this->steps->checkDetails($form->categoryId, $adType, [
                'values' => $values,
                'title' => (string) ($cells['title'] ?? ''),
                'description' => (string) ($cells['description'] ?? ''),
                'price' => (string) ($cells['price'] ?? ''),
                'price_confirmed' => self::yesNo((string) ($cells['price_confirmed'] ?? '')) === true,
                'negotiable' => self::yesNo((string) ($cells['negotiable'] ?? '')) === true,
            ]);
        } catch (ValidationException $problem) {
            foreach ($problem->errors() as $key => $messages) {
                $column = match (true) {
                    str_starts_with($key, 'details.values.') => substr($key, strlen('details.values.')),
                    $key === 'details.price_confirmed' => 'price',
                    default => substr($key, strlen('details.')),
                };
                $errors[$column] = (string) ($messages[0] ?? '');
            }
        }

        $district = $this->places->named(LocationLevel::District, (string) ($cells['district'] ?? ''));
        $city = $district === null ? null : $this->city($district, (string) ($cells['city'] ?? ''));
        if ($district === null) {
            $errors['district'] = (string) __('listings::import.district_unknown', [], $locale->value);
        } elseif ($city === null) {
            $errors['city'] = (string) __('listings::import.city_unknown', ['district' => $district->name($locale)], $locale->value);
        }

        if ($errors !== [] || $payload === null || ! $save) {
            return new BulkDraftOutcome(self::ordered($errors, $form));
        }

        $phoneIds = array_slice(array_keys($this->members->find($memberId)->verifiedPhones ?? []), 0, DraftSteps::PHONES_MAX);
        $draft = ListingDraft::query()->create([
            'user_id' => $memberId,
            'category_id' => $form->categoryId,
            'ad_type' => $adType,
            'payload' => [
                ...$payload,
                'place' => ['district_id' => $district?->id, 'city_id' => $city?->id],
                'contact' => ['phone_ids' => $phoneIds, 'whatsapp' => false],
            ],
            // The photos are what is left (09 §5.5: step 2).
            'step' => 2,
        ]);

        return new BulkDraftOutcome(draftId: $draft->public_id);
    }

    /** A town of the district, by name. */
    private function city(Place $district, string $name): ?Place
    {
        return $this->places->named(LocationLevel::City, $name, $district->id);
    }

    /**
     * A cell as the form's check takes it.
     *
     * @param  array<string, mixed>  $values  the fields read before this one (a model's brand)
     */
    private static function value(FieldDefinition $field, string $cell, array $values): mixed
    {
        switch ($field->type) {
            case AttributeType::Select:
            case AttributeType::DependentSelect:
                $parent = $field->dependsOn === null ? null : ($values[$field->dependsOn] ?? null);

                return self::option($field, $cell, is_string($parent) ? $parent : null) ?? $cell;

            case AttributeType::Multiselect:
                $chosen = [];
                foreach (preg_split('/[;|\n]+/u', $cell) ?: [] as $part) {
                    if (trim($part) !== '') {
                        $chosen[] = self::option($field, trim($part), null) ?? trim($part);
                    }
                }

                return $chosen;

            case AttributeType::Boolean:
                return match (self::yesNo($cell)) {
                    true => 'yes',
                    false => 'no',
                    null => $cell,
                };

            case AttributeType::Integer:
            case AttributeType::Decimal:
                if (count($field->units) > 1 && preg_match('/^([\d\s.,]+?)\s*([^\d\s.,].*)$/u', $cell, $parts) === 1) {
                    $wanted = self::fold($parts[2]);
                    foreach ($field->units as $unit) {
                        $names = array_map(self::fold(...), [$unit->key, ...array_values($unit->labels)]);
                        if (in_array($wanted, $names, true) || in_array(rtrim($wanted, 's'), $names, true)) {
                            return ['value' => trim($parts[1]), 'unit' => $unit->key];
                        }
                    }
                }

                return $cell;

            default:
                return $cell;
        }
    }

    /** The value of the option a cell names, by its value or its name in any language; among a parent's options first. */
    private static function option(FieldDefinition $field, string $cell, ?string $parent): ?string
    {
        $wanted = self::fold($cell);
        $match = null;
        foreach ($field->options as $option) {
            if ($option->value === $cell || in_array($wanted, array_map(self::fold(...), [$option->value, ...array_values($option->labels)]), true)) {
                if ($parent === null || $option->parent === $parent) {
                    return $option->value;
                }
                $match ??= $option->value;
            }
        }

        return $match;
    }

    private static function yesNo(string $cell): ?bool
    {
        $word = self::fold($cell);

        return match (true) {
            in_array($word, self::YES, true) => true,
            in_array($word, self::NO, true) => false,
            default => null,
        };
    }

    /** A map point cannot be written in a cell [A]: the member sets it in the wizard. */
    private static function importable(FieldDefinition $field): bool
    {
        return $field->type !== AttributeType::Location;
    }

    /**
     * The fixed columns first, then the form's order.
     *
     * @param  array<string, string>  $errors
     * @return array<string, string>
     */
    private static function ordered(array $errors, CategoryForm $form): array
    {
        $order = array_flip([...self::FIXED, ...array_map(static fn (FieldDefinition $field): string => $field->key, $form->fields)]);
        uksort($errors, static fn (string $a, string $b): int => ($order[$a] ?? PHP_INT_MAX) <=> ($order[$b] ?? PHP_INT_MAX));

        return $errors;
    }

    private function form(string $categorySlug): CategoryForm
    {
        return $this->forms->form($categorySlug) ?? throw new ApiException('category_not_found', 'listings::errors.category_not_found', 404);
    }

    private static function fold(string $text): string
    {
        return mb_strtolower(Text::normalize($text, singleLine: true));
    }
}
