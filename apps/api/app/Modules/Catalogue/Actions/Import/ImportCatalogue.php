<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Actions\Import;

use App\Modules\Catalogue\Contracts\MarketData;
use App\Modules\Catalogue\Models\Attribute;
use App\Modules\Catalogue\Models\AttributeOption;
use App\Modules\Catalogue\Models\Category;
use App\Modules\Catalogue\Models\CategoryAttribute;
use App\Modules\Catalogue\Models\SafetyNotice;
use App\Modules\Catalogue\Models\Unit;
use App\Shared\Support\Csv;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Loads the catalogue seed (data/catalogue/out, K-0-12) and the safety notices
 * (data/policy/out/safety_notices.csv, K-0-14). The photo prompts and implied values (D29) come
 * with the fields and options; ImportPhotoHints also loads them on their own.
 *
 * Idempotent: rows are matched on their stable keys. Anything no longer in the files is retired,
 * never deleted (07 §1). Once staff edit the catalogue in the back office, the database is the
 * source of truth: `catalogue:import` then refuses to run without --force, which would overwrite
 * their edits. The seed creates fresh databases (development, tests, a new market).
 */
final class ImportCatalogue
{
    private const array TYPES = ['select', 'multiselect', 'dependent_select', 'integer', 'decimal', 'year', 'boolean', 'text', 'date', 'location'];

    /** @var array<string, ImportResult> */
    private array $results = [];

    /**
     * @return array<string, ImportResult>
     */
    public function __invoke(string $catalogueDir, string $safetyNoticesCsv, MarketData $market): array
    {
        $this->results = [];

        DB::transaction(function () use ($catalogueDir, $safetyNoticesCsv, $market): void {
            $this->units(Csv::read("{$catalogueDir}/units.csv"));
            $notices = $this->safetyNotices(Csv::read($safetyNoticesCsv));
            $attributes = $this->attributes(Csv::read("{$catalogueDir}/attributes.csv"));
            $this->options(Csv::read("{$catalogueDir}/options.csv"), $attributes);
            $categories = $this->categories(Csv::read("{$catalogueDir}/categories.csv"), $notices, $market);
            $this->fields(Csv::read("{$catalogueDir}/category_fields.csv"), $categories, $attributes);
        });

        return $this->results;
    }

    /** @param list<array<string, string>> $rows */
    private function units(array $rows): void
    {
        $result = $this->result('units');
        $existing = Unit::query()->get()->keyBy('key')->all();
        foreach ($rows as $row) {
            $this->save($result, $existing[$row['key']] ?? new Unit(['key' => $row['key']]), [
                'label_en' => $row['label_en'], 'label_si' => $row['label_si'], 'label_ta' => $row['label_ta'],
                'dimension' => $row['dimension'], 'factor_to_base' => (int) $row['factor_to_base'],
            ]);
        }
    }

    /**
     * @param  list<array<string, string>>  $rows
     * @return array<string, SafetyNotice>
     */
    private function safetyNotices(array $rows): array
    {
        $result = $this->result('safety_notices');
        /** @var array<string, SafetyNotice> $byKey */
        $byKey = SafetyNotice::query()->get()->keyBy('key')->all();
        $seen = [];
        foreach ($rows as $row) {
            $notice = $byKey[$row['key']] ?? new SafetyNotice(['key' => $row['key']]);
            $this->save($result, $notice, [
                'title_en' => $row['title_en'] ?? null, 'title_si' => $row['title_si'] ?? null, 'title_ta' => $row['title_ta'] ?? null,
                'short_en' => $row['short_en'], 'short_si' => $row['short_si'], 'short_ta' => $row['short_ta'],
                'checklist_en' => self::json($row['checklist_en']), 'checklist_si' => self::json($row['checklist_si']),
                'checklist_ta' => self::json($row['checklist_ta']), 'status' => 'active',
            ]);
            $byKey[$row['key']] = $notice;
            $seen[$row['key']] = true;
        }
        $this->retire($result, $byKey, $seen);

        return $byKey;
    }

    /**
     * @param  list<array<string, string>>  $rows
     * @return array<string, Attribute>
     */
    private function attributes(array $rows): array
    {
        $result = $this->result('attributes');
        /** @var array<string, Attribute> $byKey */
        $byKey = Attribute::query()->get()->keyBy('key')->all();
        $seen = [];

        foreach ($rows as $row) {
            if (! in_array($row['type'], self::TYPES, true)) {
                throw new RuntimeException("attribute {$row['key']}: unknown type {$row['type']}");
            }
            $units = $row['unit'] === '' ? [] : explode(',', $row['unit']);
            $validation = array_filter(['min' => self::number($row['min']), 'max' => self::number($row['max'])], static fn ($v) => $v !== null);

            $attribute = $byKey[$row['key']] ?? new Attribute(['key' => $row['key']]);
            $this->save($result, $attribute, [
                'label_en' => $row['label_en'], 'label_si' => $row['label_si'], 'label_ta' => $row['label_ta'],
                'type' => $row['type'], 'group' => $row['group'],
                'unit' => $units[0] ?? null, 'allowed_units' => $units,
                'validation' => $validation,
                'visible_when' => $row['visible_when'] === '' ? null : self::json($row['visible_when']),
                'help_en' => $row['help_en'] ?: null, 'help_si' => $row['help_si'] ?: null, 'help_ta' => $row['help_ta'] ?: null,
                'is_private' => $row['private'] === 'Y', 'is_fixed' => $row['fixed_column'] === 'Y',
                'vision_prompt' => ImportPhotoHints::prompt($row), 'status' => 'active',
            ]);
            $byKey[$row['key']] = $attribute;
            $seen[$row['key']] = true;
        }

        foreach ($rows as $row) { // second pass: dependencies between attributes
            $dependsOn = $row['depends_on'] === '' ? null : ($byKey[$row['depends_on']] ?? throw new RuntimeException("attribute {$row['key']}: depends on unknown {$row['depends_on']}"));
            $attribute = $byKey[$row['key']];
            if ($attribute->depends_on_attribute_id !== $dependsOn?->id) {
                $attribute->update(['depends_on_attribute_id' => $dependsOn?->id]);
            }
        }
        $this->retire($result, $byKey, $seen);

        return $byKey;
    }

    /**
     * @param  list<array<string, string>>  $rows
     * @param  array<string, Attribute>  $attributes
     */
    private function options(array $rows, array $attributes): void
    {
        $result = $this->result('attribute_options');
        /** @var array<string, AttributeOption> $byKey "attributeId:value" */
        $byKey = [];
        foreach (AttributeOption::query()->get() as $option) {
            $byKey[$option->attribute_id.':'.$option->value] = $option;
        }
        $seen = [];

        foreach ($rows as $row) {
            $attribute = $attributes[$row['attribute']] ?? throw new RuntimeException("option {$row['key']}: unknown attribute {$row['attribute']}");
            $parentId = null;
            if ($row['parent'] !== '') {
                $parentAttributeId = $attribute->depends_on_attribute_id ?? throw new RuntimeException("option {$row['attribute']}.{$row['key']}: has a parent but {$row['attribute']} depends on nothing");
                $parentId = ($byKey[$parentAttributeId.':'.$row['parent']] ?? throw new RuntimeException("option {$row['attribute']}.{$row['key']}: parent {$row['parent']} must come earlier"))->id;
            }

            $id = $attribute->id.':'.$row['key'];
            $option = $byKey[$id] ?? new AttributeOption(['attribute_id' => $attribute->id, 'value' => $row['key']]);
            $this->save($result, $option, [
                'parent_option_id' => $parentId, 'position' => (int) $row['position'],
                'label_en' => $row['label_en'], 'label_si' => $row['label_si'], 'label_ta' => $row['label_ta'],
                'aliases' => $option->aliases ?? [], 'implies' => ImportPhotoHints::implies($row), 'status' => 'active',
            ]);
            $byKey[$id] = $option;
            $seen[$id] = true;
        }
        $this->retire($result, $byKey, $seen);
    }

    /**
     * @param  list<array<string, string>>  $rows
     * @param  array<string, SafetyNotice>  $notices
     * @return array<string, Category>
     */
    private function categories(array $rows, array $notices, MarketData $market): array
    {
        $result = $this->result('categories');
        /** @var array<string, Category> $byKey */
        $byKey = Category::query()->where('market_id', $market->id)->get()->keyBy('key')->all();
        $slugs = self::slugs($rows);
        $factor = $market->currency->factor();
        $seen = [];

        foreach ($rows as $row) {
            $parent = $row['parent'] === '' ? null : ($byKey[$row['parent']] ?? throw new RuntimeException("category {$row['key']}: parent {$row['parent']} must come earlier"));
            $notice = $row['safety_notice'] === '' ? null : ($notices[$row['safety_notice']] ?? throw new RuntimeException("category {$row['key']}: unknown safety notice {$row['safety_notice']}"));

            $category = $byKey[$row['key']] ?? new Category(['market_id' => $market->id, 'key' => $row['key']]);
            $this->save($result, $category, [
                'parent_id' => $parent?->id, 'slug' => $slugs[$row['key']], 'position' => (int) $row['position'],
                'name_en' => $row['name_en'], 'name_si' => $row['name_si'], 'name_ta' => $row['name_ta'],
                'icon' => ($row['icon'] ?? '') === '' ? null : $row['icon'],
                'allowed_ad_types' => explode(',', $row['allowed_ad_types']),
                'review_mode' => $row['review_mode'], 'required_verification' => $row['required_verification'],
                'price_required' => $row['price_required'] === 'Y',
                'price_min_minor' => $row['price_min'] === '' ? null : (int) $row['price_min'] * $factor,
                'price_max_minor' => $row['price_max'] === '' ? null : (int) $row['price_max'] * $factor,
                'ad_lifetime_days' => (int) $row['ad_lifetime_days'],
                'photo_min' => (int) $row['photo_min'], 'photo_max' => (int) $row['photo_max'],
                'safety_notice_id' => $notice?->id,
                'status' => $row['status'] === 'hidden' ? 'hidden' : 'active',
            ]);
            $path = ($parent->path ?? '/').$category->id.'/';
            if ($category->path !== $path) {
                $category->update(['path' => $path]);
            }
            $byKey[$row['key']] = $category;
            $seen[$row['key']] = true;
        }
        $this->retire($result, $byKey, $seen);

        return $byKey;
    }

    /**
     * @param  list<array<string, string>>  $rows
     * @param  array<string, Category>  $categories
     * @param  array<string, Attribute>  $attributes
     */
    private function fields(array $rows, array $categories, array $attributes): void
    {
        $result = $this->result('category_attributes');
        /** @var array<string, CategoryAttribute> $byKey "categoryId:attributeId" */
        $byKey = [];
        foreach (CategoryAttribute::query()->get() as $field) {
            $byKey[$field->category_id.':'.$field->attribute_id] = $field;
        }
        $seen = [];

        foreach ($rows as $row) {
            $category = $categories[$row['category']] ?? throw new RuntimeException("field {$row['attribute']}: unknown category {$row['category']}");
            $attribute = $attributes[$row['attribute']] ?? throw new RuntimeException("field in {$row['category']}: unknown attribute {$row['attribute']}");
            $requiredFor = $row['required_for'] === '' ? [] : explode(',', $row['required_for']);

            $id = $category->id.':'.$attribute->id;
            $field = $byKey[$id] ?? new CategoryAttribute(['category_id' => $category->id, 'attribute_id' => $attribute->id]);
            $this->save($result, $field, [
                'position' => (int) $row['position'], 'group' => $row['group'],
                'is_required' => $requiredFor !== [], 'required_for_types' => $requiredFor,
                'required_unless' => $row['required_unless'] === '' ? null : self::json($row['required_unless']),
                'is_filterable' => $row['filterable'] === 'Y', 'show_on_card' => $row['show_on_card'] === 'Y',
                'options_subset' => $row['options_subset'] === '' ? null : explode(',', $row['options_subset']),
                'visible_when' => $attribute->visible_when,
                'status' => 'active',
            ]);
            $byKey[$id] = $field;
            $seen[$id] = true;
        }
        $this->retire($result, $byKey, $seen);
    }

    /**
     * URL slugs, unique per market: the last part of the key ("vehicles.cars" -> "cars"). Where two
     * categories would share one ("vehicles.parts", "mobiles.parts"), each takes its parent's prefix
     * ("vehicles-parts"); a top-level category keeps the plain name.
     *
     * @param  list<array<string, string>>  $rows
     * @return array<string, string>
     */
    public static function slugs(array $rows): array
    {
        $plain = [];
        foreach ($rows as $row) {
            $parts = explode('.', $row['key']);
            $plain[$row['key']] = str_replace('_', '-', end($parts));
        }
        $counts = array_count_values($plain);

        $slugs = [];
        foreach ($rows as $row) {
            $slug = $plain[$row['key']];
            if ($counts[$slug] > 1 && $row['parent'] !== '') {
                $slug = str_replace('_', '-', $row['parent']).'-'.$slug;
            }
            $slugs[$row['key']] = $slug;
        }

        if (count(array_unique($slugs)) !== count($slugs)) {
            throw new RuntimeException('category slugs are not unique: '.implode(', ', array_keys(array_filter(array_count_values($slugs), static fn (int $n): bool => $n > 1))));
        }

        return $slugs;
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function save(ImportResult $result, Model $model, array $values): void
    {
        $model->fill($values);
        $wasCreated = ! $model->exists;
        $wasChanged = $model->isDirty();
        $model->save();
        $result->count($wasCreated, $wasChanged);
    }

    /**
     * @param  array<string, Model>  $existing
     * @param  array<string, true>  $seen
     */
    private function retire(ImportResult $result, array $existing, array $seen): void
    {
        foreach ($existing as $key => $model) {
            if (! isset($seen[$key]) && $model->getAttribute('status') !== 'retired') {
                $model->update(['status' => 'retired']);
                $result->retired++;
            }
        }
    }

    private function result(string $table): ImportResult
    {
        return $this->results[$table] = new ImportResult($table);
    }

    private static function number(string $value): int|float|string|null
    {
        if ($value === '') {
            return null;
        }
        if (! is_numeric($value)) {
            return $value; // e.g. "current_year+1"
        }

        // Decimal limits stay decimal (land size: at least 0.5 perches).
        return str_contains($value, '.') ? (float) $value : (int) $value;
    }

    /**
     * @return array<mixed>
     */
    private static function json(string $value): array
    {
        /** @var array<mixed> $decoded */
        $decoded = json_decode($value, true, flags: JSON_THROW_ON_ERROR);

        return $decoded;
    }
}
