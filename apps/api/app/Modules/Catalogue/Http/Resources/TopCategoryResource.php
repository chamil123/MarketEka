<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Http\Resources;

use App\Modules\Catalogue\Contracts\AdType;
use App\Modules\Catalogue\Http\Localized;
use App\Modules\Catalogue\Models\Category;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A top-level category with its subcategories. Hidden categories (not open yet) are left out.
 *
 * @mixin Category
 */
final class TopCategoryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Category $category */
        $category = $this->resource;

        return [
            'key' => (string) $category->key,
            'slug' => (string) $category->slug,
            'name' => Localized::text($category, 'name'),
            /** The website's icon for it (a key of its icon set), or null: then it draws a plain tag. */
            'icon' => $category->icon,
            /** @var list<AdType> */
            'ad_types' => array_map(static fn (string $t): AdType => AdType::from($t), $category->allowed_ad_types),
            'children' => CategoryResource::collection($category->children->where('status', 'active')->sortBy('position')->values()),
        ];
    }
}
