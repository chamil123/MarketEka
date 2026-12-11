<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Http\Resources;

use App\Modules\Catalogue\Contracts\FieldDefinition;
use App\Modules\Catalogue\Contracts\FieldOption;
use App\Modules\Catalogue\Contracts\FieldUnit;
use App\Shared\I18n\Locale;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One field of a category's posting form (07 §2.3): enough for the website to draw the form and
 * the filter, and to check input before sending it. The API checks again with the same rules
 * (`POST /categories/{slug}/form/check`, K-1-21).
 *
 * @mixin FieldDefinition
 */
final class FieldResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var FieldDefinition $field */
        $field = $this->resource;
        $locale = Locale::current();

        return [
            // Stable machine name, also the key in the ad's attribute values.
            'key' => (string) $field->key,
            'label' => $field->label($locale),
            'help' => $field->helpText($locale),
            // Decides the input and the filter that are drawn.
            'type' => $field->type,
            // Form section: basics, details, features, extras or private.
            'group' => (string) $field->group,
            /** @var list<array{key: string, label: string}> Units the seller may enter; the first is the default. */
            'units' => array_map(static fn (FieldUnit $unit): array => ['key' => $unit->key, 'label' => $unit->label($locale)], $field->units),
            /** @var array{min?: int|string, max?: int|string} Limits; max may be "current_year+1". */
            'validation' => (object) $field->validation,
            // Ad types for which the field is required.
            'required_for' => $field->requiredFor,
            /** @var array<string, list<string>>|null Not required when another field has one of these values. */
            'required_unless' => $field->requiredUnless === null ? null : (object) $field->requiredUnless,
            /** @var array<string, list<string>>|null Shown only when another field has one of these values. */
            'visible_when' => $field->visibleWhen === null ? null : (object) $field->visibleWhen,
            // The field whose value narrows this one's options (model depends on brand).
            'depends_on' => $field->dependsOn,
            'filterable' => (bool) $field->filterable,
            'on_card' => (bool) $field->onCard,
            // Collected but never shown publicly (chassis number, IMEI).
            'private' => (bool) $field->private,
            /** @var list<array{value: string, label: string, parent: string|null}> For select fields; parent is the option of depends_on it belongs to. */
            'options' => array_map(static fn (FieldOption $option): array => [
                'value' => (string) $option->value,
                'label' => $option->label($locale),
                'parent' => $option->parent,
            ], $field->options),
        ];
    }
}
