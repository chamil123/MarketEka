<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Contracts;

use App\Shared\I18n\Locale;

/**
 * One icon of the category icon set: its name in three languages and its drawing, a list of
 * flat shapes in a 48x48 view box. Each shape is `el` (path, circle, ellipse, rect, line or
 * polygon) and its SVG attributes (geometry, fill, stroke, opacity), checked when imported
 * (CategoryIcons::SHAPES). Draw them one by one, never as markup.
 */
final readonly class CategoryIconData
{
    /**
     * @param  array{en: string, si: string, ta: string}  $labels
     * @param  list<array<string, string>>  $shapes
     */
    public function __construct(
        public string $key,
        public array $labels,
        public string $viewBox,
        public array $shapes,
    ) {}

    public function label(Locale $locale): string
    {
        return $this->labels[$locale->value];
    }

    /**
     * As the API and the back office send it.
     *
     * @return array{key: string, label: string, view_box: string, shapes: list<array<string, string>>}
     */
    public function toArray(Locale $locale): array
    {
        return ['key' => $this->key, 'label' => $this->label($locale), 'view_box' => $this->viewBox, 'shapes' => $this->shapes];
    }
}
