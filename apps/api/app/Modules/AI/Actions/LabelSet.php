<?php

declare(strict_types=1);

namespace App\Modules\AI\Actions;

/**
 * One field to read from photos: its English sentence and its options' English names. For a
 * dependent field (a model) each label is "<parent> <option>" ("Toyota Aqua"), and `parents`
 * gives the parent field's value behind each label.
 */
final readonly class LabelSet
{
    /**
     * @param  list<string>  $labels
     * @param  array<string, string>  $values  label => option value
     * @param  array<string, string>  $parents  label => the parent field's option value (dependent fields only)
     */
    public function __construct(
        public string $field,
        public string $prompt,
        public array $labels,
        public array $values,
        public ?string $parentField = null,
        public array $parents = [],
    ) {}
}
