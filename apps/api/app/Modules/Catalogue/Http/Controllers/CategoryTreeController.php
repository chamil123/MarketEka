<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Http\Controllers;

use App\Modules\Catalogue\Actions\CatalogueCache;
use App\Modules\Catalogue\Contracts\Markets;
use App\Modules\Catalogue\Http\Resources\TopCategoryResource;
use App\Modules\Catalogue\Models\Category;
use App\Shared\I18n\Locale;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class CategoryTreeController
{
    /**
     * The category tree.
     *
     * Open categories only, in the request's language, in display order.
     *
     * @unauthenticated
     */
    public function __invoke(Markets $markets): AnonymousResourceCollection
    {
        $market = $markets->default();

        $top = CatalogueCache::remember("tree:{$market->code}:".Locale::current()->value, static fn () => Category::query()
            ->where('market_id', $market->id)
            ->whereNull('parent_id')
            ->where('status', 'active')
            ->with('children')
            ->orderBy('position')
            ->get());

        return TopCategoryResource::collection($top);
    }
}
