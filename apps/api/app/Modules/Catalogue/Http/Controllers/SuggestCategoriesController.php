<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Http\Controllers;

use App\Modules\Catalogue\Contracts\CategorySuggestions;
use App\Modules\Catalogue\Http\Resources\CategorySuggestionResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class SuggestCategoriesController
{
    public function __construct(private readonly CategorySuggestions $suggestions) {}

    /**
     * Where to post an ad, from a word the seller types (09 §5.5, step 1).
     *
     * Matches category names and the brands and models of each category, in English, Sinhala and
     * Tamil and their common spellings: "axio" suggests Vehicles › Cars with brand Toyota and
     * model Axio. Best first, at most 8.
     *
     * @unauthenticated
     */
    public function __invoke(Request $request): AnonymousResourceCollection
    {
        $data = $request->validate([
            // What the seller typed; at least 2 letters.
            'q' => ['required', 'string', 'max:60'],
        ]);

        return CategorySuggestionResource::collection($this->suggestions->suggest((string) $data['q']));
    }
}
