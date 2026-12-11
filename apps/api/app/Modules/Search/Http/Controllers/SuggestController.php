<?php

declare(strict_types=1);

namespace App\Modules\Search\Http\Controllers;

use App\Modules\Search\Http\SuggestionKind;
use App\Modules\Search\Http\Suggestions;
use App\Shared\I18n\Locale;
use App\Shared\I18n\Text;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class SuggestController
{
    public function __construct(private readonly Suggestions $suggestions) {}

    /**
     * Suggestions as the buyer types in the search box.
     *
     * Up to 8, best first: categories, and the brands and models of their forms ("axio": Toyota
     * Axio in Vehicles › Cars), then searches other buyers made and found ads with. Matched in
     * English, Sinhala and Tamil and their common spellings. Each says where it leads (`target`):
     * words, a category, and the category's filters it chooses (`vehicle_brand=toyota`), as the
     * search's own parameters. Nothing under 2 letters.
     *
     * @unauthenticated
     */
    public function __invoke(Request $request): JsonResponse
    {
        $data = $request->validate([
            // What the buyer has typed so far.
            'q' => ['required', 'string', 'max:100'],
        ]);
        $typed = Text::normalize((string) $data['q'], singleLine: true);

        return response()->json([
            /** @var list<array{kind: SuggestionKind, label: string, context: list<string>, target: array{q: string|null, category: string|null, filters: array<string, string>}}> `label` is what to show; `context` is where it is ("Vehicles", "Cars"). */
            'data' => Text::length($typed) < Suggestions::MIN_LENGTH ? [] : $this->suggestions->for($typed, Locale::current()),
        ]);
    }
}
