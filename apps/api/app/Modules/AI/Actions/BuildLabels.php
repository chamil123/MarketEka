<?php

declare(strict_types=1);

namespace App\Modules\AI\Actions;

use App\Modules\Catalogue\Contracts\AttributeType;
use App\Modules\Catalogue\Contracts\CategoryForm;
use App\Modules\Catalogue\Contracts\FieldDefinition;
use App\Modules\Catalogue\Contracts\FieldOption;
use App\Shared\I18n\Locale;

/**
 * What to ask the photo reader for a category (D29): every field of its form that has a photo
 * sentence (`visionPrompt`, catalogue data), with its options' English names. "Other" is never
 * asked: it is not something a photo shows. Nothing here names a category or a field.
 */
final class BuildLabels
{
    /**
     * @return list<LabelSet>
     */
    public function for(CategoryForm $form): array
    {
        $sets = [];
        foreach ($form->fields as $field) {
            if ($field->visionPrompt === null || ! in_array($field->type, [AttributeType::Select, AttributeType::DependentSelect], true)) {
                continue;
            }
            $set = $field->type === AttributeType::DependentSelect ? self::dependent($form, $field) : self::single($field);
            if ($set !== null && count($set->labels) >= 2) {
                $sets[] = $set;
            }
        }

        return $sets;
    }

    /** An option that stands for "anything else" (`other`, `toyota_other`): never suggested. */
    public static function isOther(FieldOption $option): bool
    {
        return $option->value === 'other' || str_ends_with($option->value, '_other');
    }

    private static function single(FieldDefinition $field): LabelSet
    {
        $labels = [];
        $values = [];
        foreach ($field->options as $option) {
            $label = self::english($option);
            if (self::isOther($option) || isset($values[$label])) {
                continue;
            }
            $labels[] = $label;
            $values[$label] = $option->value;
        }

        return new LabelSet($field->key, (string) $field->visionPrompt, $labels, $values);
    }

    private static function dependent(CategoryForm $form, FieldDefinition $field): ?LabelSet
    {
        $parent = $field->dependsOn === null ? null : $form->field($field->dependsOn);
        if ($parent === null) {
            return null;
        }
        $labels = [];
        $values = [];
        $parents = [];
        foreach ($field->options as $option) {
            $owner = $option->parent === null ? null : $parent->option($option->parent);
            if ($owner === null || self::isOther($option) || self::isOther($owner)) {
                continue;
            }
            $label = self::english($owner).' '.self::english($option);
            if (isset($values[$label])) {
                continue;
            }
            $labels[] = $label;
            $values[$label] = $option->value;
            $parents[$label] = $owner->value;
        }

        return new LabelSet($field->key, (string) $field->visionPrompt, $labels, $values, $parent->key, $parents);
    }

    private static function english(FieldOption $option): string
    {
        return trim($option->label(Locale::English));
    }
}
