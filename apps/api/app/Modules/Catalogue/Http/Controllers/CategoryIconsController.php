<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Http\Controllers;

use App\Modules\Catalogue\Contracts\CategoryIconData;
use App\Modules\Catalogue\Contracts\CategoryIcons;
use App\Shared\I18n\Locale;
use Illuminate\Http\JsonResponse;

final class CategoryIconsController
{
    public function __construct(private readonly CategoryIcons $icons) {}

    /**
     * The category icons.
     *
     * Every drawing a category can show, by key: a category names its own (`icon` in the
     * category tree and in search). Each drawing is a list of flat shapes in its view box
     * (48x48): `el` is path, circle, ellipse, rect, line or polygon, and the other keys are its
     * SVG attributes (geometry, fill, stroke, opacity), checked when the set was loaded. Draw the
     * shapes one by one, never as markup. A key not listed here is drawn as `tag`. `label` names
     * the drawing in the request's language. Changes only with a release.
     *
     * @unauthenticated
     */
    public function __invoke(): JsonResponse
    {
        $locale = Locale::current();

        return response()->json([
            /** @var list<array{key: string, label: string, view_box: string, shapes: list<array<string, string>>}> In the set's order. */
            'data' => array_map(static fn (CategoryIconData $icon): array => $icon->toArray($locale), $this->icons->active()),
        ]);
    }
}
