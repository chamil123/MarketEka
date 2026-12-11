<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Http\Resources;

use App\Modules\Catalogue\Contracts\CategorySuggestion;
use App\Shared\I18n\Locale;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A place to post an ad, with the values the typed word already gives.
 *
 * @mixin CategorySuggestion
 */
final class CategorySuggestionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var CategorySuggestion $suggestion */
        $suggestion = $this->resource;
        $locale = Locale::current();

        return [
            // The category's web address: post with it (POST /api/v1/posting/drafts).
            'category' => (string) $suggestion->slug,
            /** @var list<string> Names from the top category down, in the request's language: ["Vehicles", "Cars"]. */
            'path' => array_map('strval', $suggestion->pathIn($locale)),
            /** @var list<array{key: string, value: string, label: string}> Field values to start the ad with: brand, then model. */
            'presets' => array_map(static fn (array $preset): array => [
                'key' => (string) $preset['key'],
                'value' => (string) $preset['value'],
                'label' => (string) ($preset['labels'][$locale->value] ?? $preset['labels']['en'] ?? $preset['value']),
            ], $suggestion->presets),
        ];
    }
}
