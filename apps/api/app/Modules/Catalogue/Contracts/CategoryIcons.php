<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Contracts;

/**
 * The category icon set (data/catalogue src/icons): the drawings a category can show on the
 * website. Staff choose one for a category in the back office (CategoryEditor); nobody draws or
 * uploads one there. A category names its icon by key; the website draws a key it cannot find
 * as the price tag (`FALLBACK`).
 */
interface CategoryIcons
{
    /** The icon drawn for a category without one, or with a key no longer in the set. */
    public const string FALLBACK = 'tag';

    /**
     * What a drawing may hold: each element and the attributes it may carry (besides PAINT).
     * The importer refuses anything else, and the front ends draw nothing else.
     */
    public const array SHAPES = [
        'path' => ['d'],
        'circle' => ['cx', 'cy', 'r'],
        'ellipse' => ['cx', 'cy', 'rx', 'ry'],
        'rect' => ['x', 'y', 'width', 'height', 'rx', 'ry'],
        'line' => ['x1', 'y1', 'x2', 'y2'],
        'polygon' => ['points'],
    ];

    /** The paint any shape may carry. */
    public const array PAINT = ['fill', 'stroke', 'stroke-width', 'stroke-linecap', 'stroke-linejoin', 'opacity', 'fill-opacity', 'stroke-opacity', 'fill-rule'];

    /**
     * Icons staff can choose, in the pack's order.
     *
     * @return list<CategoryIconData>
     */
    public function active(): array;

    /** Whether staff can choose this key (an active icon). */
    public function exists(string $key): bool;
}
