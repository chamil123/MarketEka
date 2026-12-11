<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Actions\Editor;

use App\Modules\Catalogue\Contracts\AdType;
use App\Modules\Catalogue\Contracts\AttributeType;
use App\Modules\Catalogue\Contracts\CatalogueStatus;
use App\Modules\Catalogue\Contracts\CategoryEditor;
use App\Modules\Catalogue\Contracts\CategoryIconData;
use App\Modules\Catalogue\Contracts\CategoryIcons;
use App\Modules\Catalogue\Contracts\FieldGroup;
use App\Modules\Catalogue\Contracts\Markets;
use App\Modules\Catalogue\Contracts\ReviewMode;
use App\Modules\Catalogue\Contracts\VerificationLevel;
use App\Modules\Catalogue\Models\Attribute;
use App\Modules\Catalogue\Models\Category;
use App\Modules\Catalogue\Models\CategoryAttribute;
use App\Modules\Catalogue\Models\SafetyNotice;
use App\Shared\I18n\Locale;
use App\Shared\I18n\Text;
use App\Shared\Table\TableQuery;
use App\Shared\Table\TableResult;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * @phpstan-import-type CategoryRowData from CategoryEditor
 * @phpstan-import-type CategoryData from CategoryEditor
 * @phpstan-import-type FieldData from CategoryEditor
 */
final class EloquentCategoryEditor implements CategoryEditor
{
    /** Types whose values are numbers, so a field can narrow their range. */
    private const array NUMERIC = [AttributeType::Integer, AttributeType::Decimal, AttributeType::Year];

    public function __construct(
        private readonly Markets $markets,
        private readonly CatalogueChanges $changes,
        private readonly CategoryIcons $icons,
    ) {}

    public function table(TableQuery $query): TableResult
    {
        $all = $this->categories()->withCount(['fields' => static fn (Builder $q) => $q->where('status', CatalogueStatus::Active->value)])->get();
        $byParent = $all->groupBy(static fn (Category $c): int => $c->parent_id ?? 0);
        $status = CatalogueStatus::tryFrom((string) $query->filter('status'));
        $top = $query->filter('top');

        $rows = [];
        foreach ($byParent->get(0, collect())->sortBy(['position', 'id']) as $parent) {
            if ($top !== null && $parent->key !== $top) {
                continue;
            }
            foreach ([$parent, ...$byParent->get($parent->id, collect())->sortBy(['position', 'id'])->all()] as $category) {
                /** @var Category $category */
                if (($status !== null && $category->status !== $status->value)
                    || ! $query->matches($category->name_en, $category->name_si, $category->name_ta, $category->key, $category->slug)) {
                    continue;
                }
                $rows[] = [
                    'id' => $category->id,
                    'key' => $category->key,
                    'slug' => $category->slug,
                    'depth' => $category->parent_id === null ? 0 : 1,
                    'name_en' => $category->name_en,
                    'name_si' => $category->name_si,
                    'name_ta' => $category->name_ta,
                    'status' => $category->status,
                    'ad_types' => $category->allowed_ad_types,
                    'review_mode' => $category->review_mode,
                    'fields' => (int) $category->getAttribute('fields_count'),
                ];
            }
        }

        return $query->paginateList($rows);
    }

    public function find(int $id): ?array
    {
        $category = $this->categories()->with(['parent', 'fields.attribute'])->withCount('children')->find($id);
        if ($category === null) {
            return null;
        }
        $factor = $this->markets->default()->currency->factor();

        return [
            'id' => $category->id,
            'key' => $category->key,
            'slug' => $category->slug,
            'parent' => $category->parent === null ? null : ['id' => $category->parent->id, 'name' => $category->parent->name_en],
            'name_en' => $category->name_en,
            'name_si' => $category->name_si,
            'name_ta' => $category->name_ta,
            'icon' => $category->icon,
            'position' => $category->position,
            'status' => $category->status,
            'allowed_ad_types' => $category->allowed_ad_types,
            'review_mode' => $category->review_mode,
            'required_verification' => $category->required_verification,
            'price_required' => $category->price_required,
            'price_min' => $category->price_min_minor === null ? null : intdiv($category->price_min_minor, $factor),
            'price_max' => $category->price_max_minor === null ? null : intdiv($category->price_max_minor, $factor),
            'free_active_ads_private' => $category->free_active_ads_private === null ? null : (int) $category->free_active_ads_private,
            'ad_lifetime_days' => $category->ad_lifetime_days,
            'photo_min' => $category->photo_min,
            'photo_max' => $category->photo_max,
            'safety_notice_id' => $category->safety_notice_id === null ? null : (int) $category->safety_notice_id,
            'children' => (int) $category->getAttribute('children_count'),
            'fields' => $category->fields->sortBy(['position', 'id'])->map(static fn (CategoryAttribute $field): array => self::fieldRow($field))->values()->all(),
        ];
    }

    public function choices(): array
    {
        return [
            'parents' => $this->categories()->whereNull('parent_id')->orderBy('position')->get()
                ->map(static fn (Category $c): array => ['id' => $c->id, 'key' => $c->key, 'name' => $c->name_en])->values()->all(),
            'safety_notices' => SafetyNotice::query()->where('status', CatalogueStatus::Active->value)->orderBy('key')->get()
                ->map(static fn (SafetyNotice $n): array => ['id' => $n->id, 'key' => $n->key, 'name' => $n->title_en ?? $n->short_en])->values()->all(),
            'attributes' => Attribute::query()->where('status', CatalogueStatus::Active->value)->where('is_fixed', false)->orderBy('key')->get()
                ->map(static fn (Attribute $a): array => ['id' => $a->id, 'key' => $a->key, 'label' => $a->label_en, 'type' => $a->type])->values()->all(),
            'icons' => array_map(static fn (CategoryIconData $icon): array => $icon->toArray(Locale::current()), $this->icons->active()),
        ];
    }

    public function create(array $input, int $staffId): int
    {
        $market = $this->markets->default();
        $data = $this->changes->validate($input, [
            'parent_id' => ['nullable', 'integer', Rule::exists('categories', 'id')->where('market_id', $market->id)->whereNull('parent_id')],
            'key' => ['required', 'string', 'max:40', 'regex:/^[a-z][a-z0-9_]*$/'],
            'slug' => ['required', 'string', 'max:64', 'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/', Rule::unique('categories', 'slug')->where('market_id', $market->id)],
            'name_en' => ['required', 'string', 'max:96'],
            'name_si' => ['required', 'string', 'max:96'],
            'name_ta' => ['required', 'string', 'max:96'],
            'copy_fields_from' => ['nullable', 'integer', Rule::exists('categories', 'id')->where('market_id', $market->id)],
        ]);

        $parent = isset($data['parent_id']) ? $this->categories()->findOrFail((int) $data['parent_id']) : null;
        $key = ($parent === null ? '' : $parent->key.'.').$data['key'];
        if ($this->categories()->where('key', $key)->exists()) {
            throw ValidationException::withMessages(['key' => __('catalogue::editor.key_taken', ['key' => $key])]);
        }

        return DB::transaction(function () use ($data, $parent, $key, $market, $staffId): int {
            $category = new Category([
                'market_id' => $market->id,
                'parent_id' => $parent?->id,
                'key' => $key,
                'slug' => $data['slug'],
                'name_en' => Text::normalize((string) $data['name_en'], singleLine: true),
                'name_si' => Text::normalize((string) $data['name_si'], singleLine: true),
                'name_ta' => Text::normalize((string) $data['name_ta'], singleLine: true),
                'position' => (int) $this->categories()->where('parent_id', $parent?->id)->max('position') + 1,
                // Hidden until staff have set it up and made it active.
                'status' => CatalogueStatus::Hidden->value,
                'allowed_ad_types' => $parent->allowed_ad_types ?? [AdType::Sell->value, AdType::Wanted->value],
                'review_mode' => $parent->review_mode ?? ReviewMode::RiskBased->value,
                'required_verification' => $parent->required_verification ?? VerificationLevel::Phone->value,
                'price_required' => $parent->price_required ?? true,
                'price_min_minor' => $parent?->price_min_minor,
                'price_max_minor' => $parent?->price_max_minor,
                'ad_lifetime_days' => $parent->ad_lifetime_days ?? 60,
                'photo_min' => $parent->photo_min ?? 1,
                'photo_max' => $parent->photo_max ?? 10,
                'safety_notice_id' => $parent?->safety_notice_id,
                'path' => '/',
            ]);
            $this->changes->save($category, 'category', $staffId);
            $category->path = ($parent->path ?? '/').$category->id.'/';
            $category->saveQuietly();

            if (isset($data['copy_fields_from'])) {
                $this->copyFields((int) $data['copy_fields_from'], $category, $staffId);
            }

            return $category->id;
        });
    }

    public function update(int $id, array $input, int $staffId): void
    {
        $category = $this->categories()->findOrFail($id);
        $data = $this->changes->validate($input, [
            'name_en' => ['required', 'string', 'max:96'],
            'name_si' => ['required', 'string', 'max:96'],
            'name_ta' => ['required', 'string', 'max:96'],
            // One of the set, or none (the price tag). The icon it has keeps passing even once retired from the set.
            'icon' => ['sometimes', 'nullable', 'string', Rule::in([...array_map(static fn (CategoryIconData $icon): string => $icon->key, $this->icons->active()), ...array_filter([$category->icon])])],
            'position' => ['required', 'integer', 'min:0', 'max:999'],
            'status' => ['required', Rule::enum(CatalogueStatus::class)],
            'allowed_ad_types' => ['required', 'array', 'min:1'],
            'allowed_ad_types.*' => ['distinct', Rule::enum(AdType::class)],
            'review_mode' => ['required', Rule::enum(ReviewMode::class)],
            'required_verification' => ['required', Rule::enum(VerificationLevel::class)],
            'price_required' => ['required', 'boolean'],
            'price_min' => ['nullable', 'integer', 'min:0', 'max:100000000000'],
            'price_max' => ['nullable', 'integer', 'min:0', 'max:100000000000', 'gte:price_min'],
            'free_active_ads_private' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'ad_lifetime_days' => ['required', 'integer', 'min:7', 'max:365'],
            'photo_min' => ['required', 'integer', 'min:0', 'max:20'],
            'photo_max' => ['required', 'integer', 'min:1', 'max:20', 'gte:photo_min'],
            'safety_notice_id' => ['nullable', 'integer', Rule::exists('safety_notices', 'id')],
        ]);

        if ($data['status'] === CatalogueStatus::Retired->value && $category->status !== CatalogueStatus::Retired->value
            && $category->children()->where('status', '!=', CatalogueStatus::Retired->value)->exists()) {
            throw ValidationException::withMessages(['status' => __('catalogue::editor.retire_children_first')]);
        }

        $factor = $this->markets->default()->currency->factor();
        /** @var list<string> $types */
        $types = $data['allowed_ad_types'];
        $category->fill([
            'name_en' => Text::normalize((string) $data['name_en'], singleLine: true),
            'name_si' => Text::normalize((string) $data['name_si'], singleLine: true),
            'name_ta' => Text::normalize((string) $data['name_ta'], singleLine: true),
            'position' => (int) $data['position'],
            'status' => $data['status'],
            // in the order of 07 §2.1, whatever order they were ticked in
            'allowed_ad_types' => array_values(array_filter(array_map(static fn (AdType $t): string => $t->value, AdType::cases()), static fn (string $t): bool => in_array($t, $types, true))),
            'review_mode' => $data['review_mode'],
            'required_verification' => $data['required_verification'],
            'price_required' => (bool) $data['price_required'],
            'price_min_minor' => isset($data['price_min']) ? (int) $data['price_min'] * $factor : null,
            'price_max_minor' => isset($data['price_max']) ? (int) $data['price_max'] * $factor : null,
            'free_active_ads_private' => isset($data['free_active_ads_private']) ? (int) $data['free_active_ads_private'] : null,
            'ad_lifetime_days' => (int) $data['ad_lifetime_days'],
            'photo_min' => (int) $data['photo_min'],
            'photo_max' => (int) $data['photo_max'],
            'safety_notice_id' => isset($data['safety_notice_id']) ? (int) $data['safety_notice_id'] : null,
        ]);
        if (array_key_exists('icon', $data)) {
            $category->icon = $data['icon'] === null ? null : (string) $data['icon'];
        }
        $this->changes->save($category, 'category', $staffId);
    }

    public function addField(int $categoryId, int $attributeId, int $staffId): int
    {
        $category = $this->categories()->findOrFail($categoryId);
        $attribute = Attribute::query()->where('status', CatalogueStatus::Active->value)->where('is_fixed', false)->find($attributeId)
            ?? throw ValidationException::withMessages(['attribute_id' => __('catalogue::editor.attribute_unavailable')]);

        $field = CategoryAttribute::query()->where('category_id', $category->id)->where('attribute_id', $attribute->id)->first();
        if ($field !== null && $field->status !== CatalogueStatus::Retired->value) {
            throw ValidationException::withMessages(['attribute_id' => __('catalogue::editor.field_exists')]);
        }

        $field ??= new CategoryAttribute([
            'category_id' => $category->id,
            'attribute_id' => $attribute->id,
            'group' => $attribute->group,
            'required_for_types' => [],
            'is_required' => false,
            'visible_when' => $attribute->visible_when,
        ]);
        $field->fill([
            'status' => CatalogueStatus::Active->value,
            'position' => (int) CategoryAttribute::query()->where('category_id', $category->id)->max('position') + 1,
        ]);
        $this->changes->save($field, 'field', $staffId);

        return $field->id;
    }

    public function updateField(int $fieldId, array $input, int $staffId): void
    {
        $field = $this->field($fieldId);
        $type = AttributeType::from($field->attribute->type);
        $numeric = in_array($type, self::NUMERIC, true);

        $data = $this->changes->validate($input, [
            'group' => ['required', Rule::enum(FieldGroup::class)],
            'required_for_types' => ['present', 'array'],
            'required_for_types.*' => ['distinct', Rule::in($field->category->allowed_ad_types)],
            'is_filterable' => ['required', 'boolean'],
            'is_sortable' => ['required', 'boolean'],
            'show_on_card' => ['required', 'boolean'],
            'min' => $numeric ? ['nullable', 'integer'] : ['prohibited'],
            'max' => $numeric ? ['nullable', 'integer', 'gte:min'] : ['prohibited'],
            'status' => ['required', Rule::enum(CatalogueStatus::class)],
        ]);

        $onCard = CategoryAttribute::query()->where('category_id', $field->category_id)->where('id', '!=', $field->id)
            ->where('status', CatalogueStatus::Active->value)->where('show_on_card', true)->count();
        if ($data['show_on_card'] && $data['status'] === CatalogueStatus::Active->value && $onCard >= self::MAX_ON_CARD) {
            throw ValidationException::withMessages(['show_on_card' => __('catalogue::editor.card_full', ['max' => self::MAX_ON_CARD])]);
        }

        /** @var list<string> $requiredFor */
        $requiredFor = $data['required_for_types'];
        $validation = array_filter(['min' => $data['min'] ?? null, 'max' => $data['max'] ?? null], static fn ($v): bool => $v !== null);
        $field->fill([
            'group' => $data['group'],
            'required_for_types' => array_values(array_intersect($field->category->allowed_ad_types, $requiredFor)),
            'is_required' => $requiredFor !== [],
            'is_filterable' => (bool) $data['is_filterable'],
            'is_sortable' => (bool) $data['is_sortable'],
            'show_on_card' => (bool) $data['show_on_card'],
            // null keeps the attribute's own range (07 §2.3)
            'validation' => $validation === [] ? null : array_map('intval', $validation),
            'status' => $data['status'],
        ]);
        $this->changes->save($field, 'field', $staffId);
    }

    public function moveField(int $fieldId, bool $up, int $staffId): void
    {
        $field = $this->field($fieldId);

        DB::transaction(function () use ($field, $up, $staffId): void {
            /** @var list<CategoryAttribute> $fields */
            $fields = CategoryAttribute::query()->where('category_id', $field->category_id)->orderBy('position')->orderBy('id')->get()->all();
            $index = array_search($field->id, array_map(static fn (CategoryAttribute $f): int => $f->id, $fields), true);
            $target = $up ? (int) $index - 1 : (int) $index + 1;
            if ($index === false || ! isset($fields[$target])) {
                return;
            }
            [$fields[$index], $fields[$target]] = [$fields[$target], $fields[$index]];

            foreach ($fields as $position => $each) {
                if ($each->position !== $position + 1) {
                    $each->position = $position + 1;
                    $each->saveQuietly();
                }
            }
            $this->changes->record('catalogue.field.moved', 'field', $field->id, $staffId, ['position' => $target + 1]);
        });
    }

    public function categoryOfField(int $fieldId): ?int
    {
        $categoryId = CategoryAttribute::query()->whereKey($fieldId)
            ->whereIn('category_id', $this->categories()->select('id'))->value('category_id');

        return $categoryId === null ? null : (int) $categoryId;
    }

    private function copyFields(int $fromId, Category $to, int $staffId): void
    {
        $fields = CategoryAttribute::query()->where('category_id', $fromId)->where('status', '!=', CatalogueStatus::Retired->value)->orderBy('position')->get();
        foreach ($fields as $field) {
            $copy = $field->replicate(['category_id']);
            $copy->category_id = $to->id;
            // Requirements only for ad types the new category allows.
            $copy->required_for_types = array_values(array_intersect($field->required_for_types, $to->allowed_ad_types));
            $copy->is_required = $copy->required_for_types !== [];
            $copy->saveQuietly();
        }
        $this->changes->record('catalogue.category.fields_copied', 'category', $to->id, $staffId, ['from' => $fromId, 'fields' => $fields->count()]);
    }

    private function field(int $id): CategoryAttribute
    {
        return CategoryAttribute::query()->with(['attribute', 'category'])
            ->whereIn('category_id', $this->categories()->select('id'))->findOrFail($id);
    }

    /** @return FieldData */
    private static function fieldRow(CategoryAttribute $field): array
    {
        return [
            'id' => $field->id,
            'attribute_id' => $field->attribute_id,
            'attribute_key' => $field->attribute->key,
            'label' => $field->attribute->label_en,
            'type' => $field->attribute->type,
            'group' => $field->group,
            'position' => $field->position,
            'required_for_types' => $field->required_for_types,
            'is_filterable' => $field->is_filterable,
            'is_sortable' => $field->is_sortable,
            'show_on_card' => $field->show_on_card,
            'validation' => $field->validation,
            'options_subset' => $field->options_subset,
            'status' => $field->status,
        ];
    }

    /** @return Builder<Category> */
    private function categories(): Builder
    {
        return Category::query()->where('market_id', $this->markets->default()->id);
    }
}
