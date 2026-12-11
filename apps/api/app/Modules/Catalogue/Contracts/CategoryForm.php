<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Contracts;

/**
 * A category's posting form: its ad types and its fields in order (07 §7). Locale-independent,
 * so it can be cached once and shown in any language.
 */
final readonly class CategoryForm
{
    /**
     * @param  list<AdType>  $adTypes
     * @param  list<FieldDefinition>  $fields
     */
    public function __construct(
        public int $categoryId,
        public string $key,
        public string $slug,
        public array $adTypes,
        public array $fields,
    ) {}

    public function field(string $key): ?FieldDefinition
    {
        foreach ($this->fields as $field) {
            if ($field->key === $key) {
                return $field;
            }
        }

        return null;
    }

    public function allows(AdType $type): bool
    {
        return in_array($type, $this->adTypes, true);
    }
}
