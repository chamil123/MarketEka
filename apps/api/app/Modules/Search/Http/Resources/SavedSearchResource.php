<?php

declare(strict_types=1);

namespace App\Modules\Search\Http\Resources;

use App\Modules\Search\Actions\SavedSearches;
use App\Modules\Search\Models\SavedSearch;
use App\Shared\I18n\Locale;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A saved search (K-4-12), described in the request's language.
 *
 * @mixin SavedSearch
 */
final class SavedSearchResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var SavedSearch $search */
        $search = $this->resource;
        $about = app(SavedSearches::class)->describe($search, Locale::current());

        return [
            'id' => $search->public_id,
            // Its results page on the website, without the language: /{lang} goes before it.
            'path' => $search->path,
            // The words typed; empty without.
            'q' => $about['q'],
            /** @var list<string> The brand, then the model, in the request's language. */
            'item' => $about['item'],
            /** @var array{slug: string, name: string}|null */
            'category' => $about['category'],
            /** @var array{slug: string, name: string}|null */
            'place' => $about['place'],
            // How many other filters it has (price, year, fuel…).
            'filters' => (int) $about['filters'],
            /** @var 'daily'|'off' Its alert: a daily digest of the new ads, or none. */
            'alerts' => $search->alerts,
            // When its last digest found new ads; null: never yet.
            'last_matched_at' => $search->last_matched_at?->toIso8601ZuluString(),
            'created_at' => $search->created_at->toIso8601ZuluString(),
        ];
    }
}
