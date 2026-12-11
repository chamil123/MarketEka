<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Contracts;

use App\Shared\Table\TableQuery;
use App\Shared\Table\TableResult;
use Illuminate\Validation\ValidationException;

/**
 * Editing attributes (form fields) and their options, such as brand and model lists, for the
 * back office (K-1-20, ADM-01, 07 §8; `catalogue.manage`).
 *
 * An attribute's key, type and the attribute it depends on never change, nor does an option's
 * value: ads store them. Labels, help, groups, validation ranges, aliases, order and status can.
 * Nothing is deleted; rows are retired. Every change is in the audit log.
 *
 * @phpstan-type AttributeRowData array{id: int, key: string, type: string, label_en: string, label_si: string, label_ta: string, group: string, status: string, options: int, categories: int}
 * @phpstan-type AttributeData array{id: int, key: string, type: string, label_en: string, label_si: string, label_ta: string, help_en: string|null, help_si: string|null, help_ta: string|null, group: string, units: list<string>, min: int|float|string|null, max: int|float|string|null, depends_on: array{id: int, key: string, label: string}|null, visible_when: array<string, list<string>>|null, is_private: bool, is_fixed: bool, status: string, has_options: bool, categories: list<array{id: int, key: string, name: string}>}
 * @phpstan-type OptionRowData array{id: int, value: string, label_en: string, label_si: string, label_ta: string, parent: string|null, aliases: list<string>, position: int, status: string}
 * @phpstan-type OptionData array{id: int, attribute_id: int, value: string, label_en: string, label_si: string, label_ta: string, parent: array{value: string, label: string}|null, aliases: list<string>, position: int, status: string}
 */
interface AttributeEditor
{
    /**
     * Searches key and labels. Filters: `type`, `group`, `status`. Sorts: `key`, `label`.
     *
     * @return TableResult<AttributeRowData>
     */
    public function table(TableQuery $query): TableResult;

    /** @return AttributeData|null */
    public function find(int $id): ?array;

    /**
     * Attributes a dependent field may depend on (selects), and units, for the create form.
     *
     * @return array{parents: list<array{id: int, key: string, label: string}>, units: list<array{key: string, label: string}>}
     */
    public function choices(): array;

    /**
     * @param  array<string, mixed>  $input  key, type, label_*, help_*, group, units, min, max, depends_on_attribute_id, is_private
     *
     * @throws ValidationException
     */
    public function create(array $input, int $staffId): int;

    /**
     * @param  array<string, mixed>  $input  label_*, help_*, group, min, max, is_private, status
     *
     * @throws ValidationException
     */
    public function update(int $id, array $input, int $staffId): void;

    /**
     * The options of an attribute. Searches value, labels and aliases. Filters: `parent` (a
     * parent option's value), `status`. Sorts: `position` (default), `label`.
     *
     * @return TableResult<OptionRowData>
     */
    public function options(int $attributeId, TableQuery $query): TableResult;

    /**
     * For a dependent attribute (a model), the options of the attribute it depends on (brands).
     *
     * @return list<array{value: string, label: string}>
     */
    public function parentOptions(int $attributeId): array;

    /** @return OptionData|null */
    public function findOption(int $optionId): ?array;

    /**
     * @param  array<string, mixed>  $input  value, label_*, parent (a parent option's value), aliases, position
     *
     * @throws ValidationException
     */
    public function createOption(int $attributeId, array $input, int $staffId): int;

    /**
     * @param  array<string, mixed>  $input  label_*, aliases, position, status
     *
     * @throws ValidationException
     */
    public function updateOption(int $optionId, array $input, int $staffId): void;
}
