<?php

declare(strict_types=1);

namespace App\Modules\Search\Actions;

use App\Modules\Catalogue\Contracts\AttributeType;
use App\Modules\Catalogue\Contracts\CategoryForm;
use App\Modules\Catalogue\Contracts\FieldDefinition;

/**
 * The fields that name an item in a category (K-3-12, K-3-14): a filterable choice that another
 * field depends on (a brand), then the filterable choice that depends on it (a model). Read
 * from the form, never named in code: the cars form gives `vehicle_brand`, `vehicle_model`; a
 * form without such a pair gives none.
 *
 * They give similar ads their order, and results pages their path: /ads/kandy/cars/toyota/toyota_axio.
 */
final class ItemFields
{
    /**
     * At most two keys, the parent first.
     *
     * @return list<string>
     */
    public static function of(?CategoryForm $form): array
    {
        $choice = static fn (?FieldDefinition $f): bool => $f !== null && $f->filterable && ! $f->private
            && in_array($f->type, [AttributeType::Select, AttributeType::DependentSelect], true);

        foreach ($form->fields ?? [] as $child) {
            $parent = $child->dependsOn === null ? null : $form?->field($child->dependsOn);
            if ($choice($child) && $choice($parent) && $parent?->dependsOn === null) {
                return [(string) $parent?->key, $child->key];
            }
        }

        return [];
    }
}
