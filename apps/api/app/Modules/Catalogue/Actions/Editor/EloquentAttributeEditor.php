<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Actions\Editor;

use App\Modules\Catalogue\Contracts\AttributeEditor;
use App\Modules\Catalogue\Contracts\AttributeType;
use App\Modules\Catalogue\Contracts\CatalogueStatus;
use App\Modules\Catalogue\Contracts\FieldGroup;
use App\Modules\Catalogue\Models\Attribute;
use App\Modules\Catalogue\Models\AttributeOption;
use App\Modules\Catalogue\Models\CategoryAttribute;
use App\Modules\Catalogue\Models\Unit;
use App\Shared\I18n\Text;
use App\Shared\Table\TableQuery;
use App\Shared\Table\TableResult;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * @phpstan-import-type AttributeRowData from AttributeEditor
 * @phpstan-import-type AttributeData from AttributeEditor
 * @phpstan-import-type OptionRowData from AttributeEditor
 * @phpstan-import-type OptionData from AttributeEditor
 */
final class EloquentAttributeEditor implements AttributeEditor
{
    private const array WITH_OPTIONS = [AttributeType::Select, AttributeType::Multiselect, AttributeType::DependentSelect];

    private const array NUMERIC = [AttributeType::Integer, AttributeType::Decimal, AttributeType::Year];

    public function __construct(private readonly CatalogueChanges $changes) {}

    public function table(TableQuery $query): TableResult
    {
        $attributes = Attribute::query()
            ->withCount(['options', 'fields' => static fn (Builder $q) => $q->where('status', CatalogueStatus::Active->value)]);
        $query->applySearch($attributes, ['key', 'label_en', 'label_si', 'label_ta']);

        if (($type = AttributeType::tryFrom((string) $query->filter('type'))) !== null) {
            $attributes->where('type', $type->value);
        }
        if (($group = FieldGroup::tryFrom((string) $query->filter('group'))) !== null) {
            $attributes->where('group', $group->value);
        }
        if (($status = CatalogueStatus::tryFrom((string) $query->filter('status'))) !== null) {
            $attributes->where('status', $status->value);
        }
        $query->applySort($attributes, ['key' => 'key', 'label' => 'label_en']);

        return $query->paginate($attributes, static fn (Attribute $a): array => [
            'id' => $a->id,
            'key' => $a->key,
            'type' => $a->type,
            'label_en' => $a->label_en,
            'label_si' => $a->label_si,
            'label_ta' => $a->label_ta,
            'group' => $a->group,
            'status' => $a->status,
            'options' => (int) $a->getAttribute('options_count'),
            'categories' => (int) $a->getAttribute('fields_count'),
        ]);
    }

    public function find(int $id): ?array
    {
        $attribute = Attribute::query()->with(['dependsOn', 'fields' => static fn ($q) => $q->where('status', CatalogueStatus::Active->value)->with('category')])->find($id);
        if ($attribute === null) {
            return null;
        }

        return [
            'id' => $attribute->id,
            'key' => $attribute->key,
            'type' => $attribute->type,
            'label_en' => $attribute->label_en,
            'label_si' => $attribute->label_si,
            'label_ta' => $attribute->label_ta,
            'help_en' => $attribute->help_en,
            'help_si' => $attribute->help_si,
            'help_ta' => $attribute->help_ta,
            'group' => $attribute->group,
            'units' => $attribute->allowed_units,
            'min' => $attribute->validation['min'] ?? null,
            'max' => $attribute->validation['max'] ?? null,
            'depends_on' => $attribute->dependsOn === null ? null : ['id' => $attribute->dependsOn->id, 'key' => $attribute->dependsOn->key, 'label' => $attribute->dependsOn->label_en],
            'visible_when' => $attribute->visible_when,
            'is_private' => $attribute->is_private,
            'is_fixed' => $attribute->is_fixed,
            'status' => $attribute->status,
            'has_options' => in_array(AttributeType::from($attribute->type), self::WITH_OPTIONS, true),
            'categories' => $attribute->fields->map(static fn (CategoryAttribute $f): array => ['id' => $f->category->id, 'key' => $f->category->key, 'name' => $f->category->name_en])
                ->sortBy('key')->values()->all(),
        ];
    }

    public function choices(): array
    {
        return [
            'parents' => Attribute::query()->whereIn('type', [AttributeType::Select->value, AttributeType::DependentSelect->value])
                ->where('status', CatalogueStatus::Active->value)->orderBy('key')->get()
                ->map(static fn (Attribute $a): array => ['id' => $a->id, 'key' => $a->key, 'label' => $a->label_en])->values()->all(),
            'units' => Unit::query()->orderBy('key')->get()
                ->map(static fn (Unit $u): array => ['key' => $u->key, 'label' => $u->label_en])->values()->all(),
        ];
    }

    public function create(array $input, int $staffId): int
    {
        $type = AttributeType::tryFrom((string) ($input['type'] ?? ''));
        $data = $this->changes->validate($input, [
            'key' => ['required', 'string', 'max:48', 'regex:/^[a-z][a-z0-9_]*$/', Rule::unique('attributes', 'key')],
            'type' => ['required', Rule::enum(AttributeType::class)],
            ...self::labelRules(),
            'group' => ['required', Rule::enum(FieldGroup::class)],
            'units' => ['present', 'array', 'max:3'],
            'units.*' => ['distinct', Rule::exists('units', 'key')],
            ...self::rangeRules($type),
            'depends_on_attribute_id' => $type === AttributeType::DependentSelect
                ? ['required', 'integer', Rule::exists('attributes', 'id')->whereIn('type', [AttributeType::Select->value, AttributeType::DependentSelect->value])]
                : ['prohibited'],
            'is_private' => ['required', 'boolean'],
        ]);

        /** @var list<string> $units */
        $units = $data['units'];
        $attribute = new Attribute([
            'key' => $data['key'],
            'type' => $data['type'],
            ...self::labels($data),
            'group' => $data['group'],
            'unit' => $units[0] ?? null,
            'allowed_units' => $units,
            'validation' => self::range($data),
            'depends_on_attribute_id' => isset($data['depends_on_attribute_id']) ? (int) $data['depends_on_attribute_id'] : null,
            'is_private' => (bool) $data['is_private'],
            'is_fixed' => false,
            'status' => CatalogueStatus::Active->value,
        ]);
        $this->changes->save($attribute, 'attribute', $staffId);

        return $attribute->id;
    }

    public function update(int $id, array $input, int $staffId): void
    {
        $attribute = Attribute::query()->findOrFail($id);
        $type = AttributeType::from($attribute->type);
        $data = $this->changes->validate($input, [
            ...self::labelRules(),
            'group' => ['required', Rule::enum(FieldGroup::class)],
            ...self::rangeRules($type),
            'is_private' => ['required', 'boolean'],
            'status' => ['required', Rule::enum(CatalogueStatus::class)],
        ]);

        if ($data['status'] !== CatalogueStatus::Active->value && $attribute->status === CatalogueStatus::Active->value) {
            if ($attribute->is_fixed) {
                throw ValidationException::withMessages(['status' => __('catalogue::editor.fixed_attribute')]);
            }
            $used = $attribute->fields()->where('status', CatalogueStatus::Active->value)->count();
            if ($used > 0) {
                throw ValidationException::withMessages(['status' => __('catalogue::editor.attribute_in_use', ['count' => $used])]);
            }
        }

        $attribute->fill([
            ...self::labels($data),
            'group' => $data['group'],
            'validation' => self::range($data),
            'is_private' => (bool) $data['is_private'],
            'status' => $data['status'],
        ]);
        $this->changes->save($attribute, 'attribute', $staffId);
    }

    public function options(int $attributeId, TableQuery $query): TableResult
    {
        $attribute = Attribute::query()->findOrFail($attributeId);
        $options = AttributeOption::query()->where('attribute_id', $attribute->id)->with('parentOption');
        $query->applySearch($options, ['value', 'label_en', 'label_si', 'label_ta', 'aliases']);

        if (($parent = $query->filter('parent')) !== null && $attribute->depends_on_attribute_id !== null) {
            $options->whereIn('parent_option_id', AttributeOption::query()->where('attribute_id', $attribute->depends_on_attribute_id)->where('value', $parent)->select('id'));
        }
        if (($status = CatalogueStatus::tryFrom((string) $query->filter('status'))) !== null) {
            $options->where('status', $status->value);
        }
        $query->applySort($options, ['position' => 'position', 'label' => 'label_en']);

        return $query->paginate($options, static fn (AttributeOption $o): array => [
            'id' => $o->id,
            'value' => $o->value,
            'label_en' => $o->label_en,
            'label_si' => $o->label_si,
            'label_ta' => $o->label_ta,
            'parent' => $o->parentOption?->label_en,
            'aliases' => $o->aliases,
            'position' => $o->position,
            'status' => $o->status,
        ]);
    }

    public function parentOptions(int $attributeId): array
    {
        $parentId = Attribute::query()->whereKey($attributeId)->value('depends_on_attribute_id');
        if ($parentId === null) {
            return [];
        }

        return AttributeOption::query()->where('attribute_id', $parentId)->where('status', '!=', CatalogueStatus::Retired->value)
            ->orderBy('label_en')->get()
            ->map(static fn (AttributeOption $o): array => ['value' => $o->value, 'label' => $o->label_en])->values()->all();
    }

    public function findOption(int $optionId): ?array
    {
        $option = AttributeOption::query()->with('parentOption')->find($optionId);
        if ($option === null) {
            return null;
        }

        return [
            'id' => $option->id,
            'attribute_id' => $option->attribute_id,
            'value' => $option->value,
            'label_en' => $option->label_en,
            'label_si' => $option->label_si,
            'label_ta' => $option->label_ta,
            'parent' => $option->parentOption === null ? null : ['value' => $option->parentOption->value, 'label' => $option->parentOption->label_en],
            'aliases' => $option->aliases,
            'position' => $option->position,
            'status' => $option->status,
        ];
    }

    public function createOption(int $attributeId, array $input, int $staffId): int
    {
        $attribute = Attribute::query()->findOrFail($attributeId);
        if (! in_array(AttributeType::from($attribute->type), self::WITH_OPTIONS, true)) {
            throw ValidationException::withMessages(['value' => __('catalogue::editor.no_options', ['type' => $attribute->type])]);
        }
        $dependent = $attribute->depends_on_attribute_id !== null;

        $data = $this->changes->validate($input, [
            'value' => ['required', 'string', 'max:64', 'regex:/^[a-z0-9]+(_[a-z0-9]+)*$/', Rule::unique('attribute_options', 'value')->where('attribute_id', $attribute->id)],
            'label_en' => ['required', 'string', 'max:96'],
            'label_si' => ['required', 'string', 'max:96'],
            'label_ta' => ['required', 'string', 'max:96'],
            'parent' => $dependent
                ? ['required', 'string', Rule::exists('attribute_options', 'value')->where('attribute_id', $attribute->depends_on_attribute_id)]
                : ['prohibited'],
            ...self::aliasRules(),
            'position' => ['nullable', 'integer', 'min:0', 'max:9999'],
        ]);

        $parent = $dependent
            ? AttributeOption::query()->where('attribute_id', $attribute->depends_on_attribute_id)->where('value', $data['parent'])->firstOrFail()
            : null;
        // A model's value starts with its brand's (toyota_axio): values are unique per attribute.
        if ($parent !== null && ! str_starts_with((string) $data['value'], $parent->value.'_')) {
            throw ValidationException::withMessages(['value' => __('catalogue::editor.value_prefix', ['prefix' => $parent->value.'_'])]);
        }

        $option = new AttributeOption([
            'attribute_id' => $attribute->id,
            'parent_option_id' => $parent?->id,
            'value' => $data['value'],
            ...self::labels($data, help: false),
            'aliases' => self::aliases($data),
            'position' => isset($data['position']) ? (int) $data['position'] : (int) AttributeOption::query()->where('attribute_id', $attribute->id)->max('position') + 1,
            'status' => CatalogueStatus::Active->value,
        ]);
        $this->changes->save($option, 'option', $staffId);

        return $option->id;
    }

    public function updateOption(int $optionId, array $input, int $staffId): void
    {
        $option = AttributeOption::query()->findOrFail($optionId);
        $data = $this->changes->validate($input, [
            'label_en' => ['required', 'string', 'max:96'],
            'label_si' => ['required', 'string', 'max:96'],
            'label_ta' => ['required', 'string', 'max:96'],
            ...self::aliasRules(),
            'position' => ['required', 'integer', 'min:0', 'max:9999'],
            'status' => ['required', Rule::enum(CatalogueStatus::class)],
        ]);

        $option->fill([
            ...self::labels($data, help: false),
            'aliases' => self::aliases($data),
            'position' => (int) $data['position'],
            'status' => $data['status'],
        ]);
        $this->changes->save($option, 'option', $staffId);
    }

    /** @return array<string, mixed> */
    private static function labelRules(): array
    {
        return [
            'label_en' => ['required', 'string', 'max:96'],
            'label_si' => ['required', 'string', 'max:96'],
            'label_ta' => ['required', 'string', 'max:96'],
            // Help is optional, but never in one language only.
            'help_en' => ['nullable', 'string', 'max:300', 'required_with:help_si,help_ta'],
            'help_si' => ['nullable', 'string', 'max:300', 'required_with:help_en,help_ta'],
            'help_ta' => ['nullable', 'string', 'max:300', 'required_with:help_en,help_si'],
        ];
    }

    /**
     * Numbers for numeric types. A year's maximum may also be "current_year" or "current_year+N".
     *
     * @return array<string, mixed>
     */
    private static function rangeRules(?AttributeType $type): array
    {
        if (! in_array($type, self::NUMERIC, true)) {
            return ['min' => ['prohibited'], 'max' => ['prohibited']];
        }

        $number = $type === AttributeType::Decimal ? 'numeric' : 'integer';

        return [
            'min' => ['nullable', $number],
            'max' => $type === AttributeType::Year
                ? ['nullable', 'regex:/^(\d{4}|current_year(\+[1-9])?)$/']
                : ['nullable', $number, 'gte:min'],
        ];
    }

    /** @return array<string, mixed> */
    private static function aliasRules(): array
    {
        return [
            'aliases' => ['present', 'array', 'max:30'],
            'aliases.*' => ['string', 'max:96'],
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, string|null>
     */
    private static function labels(array $data, bool $help = true): array
    {
        $labels = [];
        foreach (['en', 'si', 'ta'] as $locale) {
            $labels["label_{$locale}"] = Text::normalize((string) $data["label_{$locale}"], singleLine: true);
            if ($help) {
                $text = Text::normalize((string) ($data["help_{$locale}"] ?? ''));
                $labels["help_{$locale}"] = $text === '' ? null : $text;
            }
        }

        return $labels;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, int|float|string>
     */
    private static function range(array $data): array
    {
        $range = [];
        foreach (['min', 'max'] as $bound) {
            $value = $data[$bound] ?? null;
            if ($value !== null && $value !== '') {
                $range[$bound] = is_numeric($value) ? $value + 0 : (string) $value;
            }
        }

        return $range;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<string>
     */
    private static function aliases(array $data): array
    {
        /** @var list<string> $aliases */
        $aliases = $data['aliases'];

        return array_values(array_unique(array_filter(
            array_map(static fn (string $a): string => Text::normalize($a, singleLine: true), $aliases),
            static fn (string $a): bool => $a !== '',
        )));
    }
}
