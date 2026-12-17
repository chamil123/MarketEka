<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Actions\Forms;

use App\Modules\Catalogue\Actions\CatalogueCache;
use App\Modules\Catalogue\Contracts\AdType;
use App\Modules\Catalogue\Contracts\AttributeType;
use App\Modules\Catalogue\Contracts\CatalogueStatus;
use App\Modules\Catalogue\Contracts\CategoryForm;
use App\Modules\Catalogue\Contracts\FieldDefinition;
use App\Modules\Catalogue\Contracts\FieldOption;
use App\Modules\Catalogue\Contracts\FieldUnit;
use App\Modules\Catalogue\Contracts\Markets;
use App\Modules\Catalogue\Models\Attribute;
use App\Modules\Catalogue\Models\AttributeOption;
use App\Modules\Catalogue\Models\Category;
use App\Modules\Catalogue\Models\CategoryAttribute;
use App\Modules\Catalogue\Models\Unit;
use App\Shared\I18n\Locale;
use Illuminate\Database\Eloquent\Model;

/**
 * Builds a category's posting form from the catalogue rows: its active fields in order, each
 * with its active options (narrowed to the category's subset), units and rules. Open categories'
 * forms are cached until the catalogue changes (CatalogueCache).
 */
final class FormDefinitions
{
    /**
     * Forms already read in this process, by catalogue version: one request (or a rebuild of the
     * search index) asks for the same form many times, and a car's form is large to unserialize.
     *
     * @var array<string, CategoryForm|null>
     */
    private array $read = [];

    private int $readVersion = 0;

    public function __construct(private readonly Markets $markets) {}

    public function bySlug(string $slug): ?CategoryForm
    {
        $market = $this->markets->default();

        return $this->remembered("form:{$market->code}:{$slug}", fn (): ?CategoryForm => $this->build(
            Category::query()->where('market_id', $market->id)->where('slug', $slug)->where('status', CatalogueStatus::Active->value)->first(),
        ));
    }

    /**
     * Any category's form by id, whatever its status (existing ads keep their category's rules).
     * Cached like bySlug: it was built afresh on every call, 7 queries each, and search, ad cards
     * and the indexer call it for every ad (found in K-3-19's measuring).
     */
    public function byId(int $id): ?CategoryForm
    {
        $market = $this->markets->default();

        return $this->remembered("form-id:{$market->code}:{$id}", fn (): ?CategoryForm => $this->build(
            Category::query()->where('market_id', $market->id)->find($id),
        ));
    }

    /**
     * @param  callable(): ?CategoryForm  $build
     */
    private function remembered(string $key, callable $build): ?CategoryForm
    {
        if ($this->readVersion !== CatalogueCache::version()) {
            [$this->read, $this->readVersion] = [[], CatalogueCache::version()];
        }
        if (! array_key_exists($key, $this->read)) {
            $this->read[$key] = CatalogueCache::remember($key, $build(...));
        }

        return $this->read[$key];
    }

    private function build(?Category $category): ?CategoryForm
    {
        if ($category === null) {
            return null;
        }

        $fields = CategoryAttribute::query()
            ->where('category_id', $category->id)
            ->where('status', CatalogueStatus::Active->value)
            ->whereHas('attribute', static fn ($q) => $q->where('status', CatalogueStatus::Active->value))
            ->with(['attribute.options' => static fn ($q) => $q->where('status', CatalogueStatus::Active->value), 'attribute.dependsOn.options'])
            ->orderBy('position')->orderBy('id')
            ->get();

        /** @var array<string, Unit> $units */
        $units = Unit::query()->get()->keyBy('key')->all();

        return new CategoryForm(
            categoryId: $category->id,
            key: $category->key,
            slug: $category->slug,
            adTypes: array_map(static fn (string $t): AdType => AdType::from($t), $category->allowed_ad_types),
            fields: $fields->map(static fn (CategoryAttribute $field): FieldDefinition => self::definition($field, $units))->values()->all(),
        );
    }

    /**
     * @param  array<string, Unit>  $units
     */
    private static function definition(CategoryAttribute $field, array $units): FieldDefinition
    {
        $attribute = $field->attribute;
        $subset = $field->options_subset;
        $parents = $attribute->dependsOn?->options->pluck('value', 'id')->all() ?? [];

        $options = [];
        foreach ($attribute->options as $option) {
            /** @var AttributeOption $option */
            if ($subset === null || in_array($option->value, $subset, true)) {
                $options[] = new FieldOption(
                    $option->value,
                    self::texts($option, 'label'),
                    $option->parent_option_id === null ? null : (string) ($parents[$option->parent_option_id] ?? ''),
                    $option->implies,
                );
            }
        }

        $type = AttributeType::from($attribute->type);

        return new FieldDefinition(
            key: $attribute->key,
            type: $type,
            labels: self::texts($attribute, 'label'),
            help: $attribute->help_en === null ? null : self::texts($attribute, 'help'),
            group: $field->group,
            units: self::fieldUnits($attribute, $units),
            // A category's own range replaces the field's (07 §2.3).
            validation: $field->validation ?? $attribute->validation,
            requiredFor: array_map(static fn (string $t): AdType => AdType::from($t), $field->required_for_types),
            requiredUnless: $field->required_unless,
            visibleWhen: $field->visible_when,
            dependsOn: $attribute->dependsOn?->key,
            filterable: $field->is_filterable,
            onCard: $field->show_on_card,
            private: $attribute->is_private,
            options: $options,
            // Only a public single choice is read from photos (D29): never a multiselect, a number,
            // text, or a field staff made private.
            visionPrompt: in_array($type, [AttributeType::Select, AttributeType::DependentSelect], true) && ! $attribute->is_private
                ? $attribute->vision_prompt : null,
        );
    }

    /**
     * The field's units, the first being the one values are stored in, each with its factor to it.
     *
     * @param  array<string, Unit>  $units
     * @return list<FieldUnit>
     */
    private static function fieldUnits(Attribute $attribute, array $units): array
    {
        $base = isset($attribute->allowed_units[0], $units[$attribute->allowed_units[0]]) ? $units[$attribute->allowed_units[0]]->factor_to_base : 1;
        $fieldUnits = [];
        foreach ($attribute->allowed_units as $key) {
            $unit = $units[$key] ?? null;
            $factor = $unit === null || $base === 0 ? 1 : $unit->factor_to_base / $base;
            $fieldUnits[] = new FieldUnit(
                $key,
                $unit === null ? ['en' => $key] : self::texts($unit, 'label'),
                $factor == (int) $factor ? (int) $factor : $factor,
            );
        }

        return $fieldUnits;
    }

    /**
     * @return array<string, string>
     */
    private static function texts(Model $model, string $field): array
    {
        $texts = [];
        foreach (Locale::codes() as $code) {
            $texts[$code] = (string) $model->getAttribute("{$field}_{$code}");
        }

        return $texts;
    }
}
