<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Http\Resources;

use App\Modules\Catalogue\Contracts\AdType;
use App\Modules\Catalogue\Http\Localized;
use App\Modules\Catalogue\Models\Category;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A subcategory in the category tree.
 *
 * @mixin Category
 */
final class CategoryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Category $category */
        $category = $this->resource;

        return [
            // Stable machine name, e.g. "vehicles.cars".
            'key' => (string) $category->key,
            // URL segment, e.g. "cars" in /si/ads/colombo/cars.
            'slug' => (string) $category->slug,
            // In the request's language.
            'name' => Localized::text($category, 'name'),
            /** @var list<AdType> Kinds of ad the category allows. */
            'ad_types' => array_map(static fn (string $t): AdType => AdType::from($t), $category->allowed_ad_types),
        ];
    }
}
