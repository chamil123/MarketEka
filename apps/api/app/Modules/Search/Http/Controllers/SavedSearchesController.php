<?php

declare(strict_types=1);

namespace App\Modules\Search\Http\Controllers;

use App\Modules\Search\Actions\SavedSearches;
use App\Modules\Search\Http\Resources\SavedSearchResource;
use App\Modules\Search\Models\SavedSearch;
use App\Shared\Http\ApiException;
use App\Shared\Limits\Limits;
use App\Shared\Limits\TooManyAttempts;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * A member's saved searches (K-4-12, SRC-06, SRC-07; 09 §3 /{lang}/search/saved): "Save search"
 * on a results page, the list with each search's daily alert, and removing one. Changes count
 * against `saved_searches` (config/limits.php).
 */
final class SavedSearchesController
{
    public function __construct(
        private readonly SavedSearches $searches,
        private readonly Limits $limits,
    ) {}

    /**
     * The member's saved searches, the newest first.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $searches = SavedSearch::query()->where('user_id', self::member($request))->orderByDesc('id')->get();

        return SavedSearchResource::collection($searches);
    }

    /**
     * Saves a results page with its daily alert on. 201 with the saved search; 200 with the one
     * saved before for the same page.
     *
     * @throws ApiException not_found (a category, item or place that does not exist), saved_searches_full (409: at most `search.saved.max`)
     * @throws ValidationException address, path
     * @throws TooManyAttempts saved_searches
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            /** @var array<string, string> The parameters of the page's search, by name, as GET /search takes them (q, category, place, item, ad_type, seller, price_min, price_max and the category's filters); page and sort are left out. */
            'address' => ['required', 'array', 'max:30'],
            // The page on the website, without the language ("/ads/kandy/cars?q=axio"), for the alert's link.
            'path' => ['required', 'string', 'max:500'],
        ]);
        $this->limits->hit('saved_searches', $request);
        $search = $this->searches->save(self::member($request), (array) $data['address'], (string) $data['path']);

        $resource = new SavedSearchResource($search);

        return $search->wasRecentlyCreated ? $resource->response()->setStatusCode(201) : $resource->response();
    }

    /**
     * Turns a saved search's daily alert on or off.
     *
     * @throws ApiException not_found
     * @throws ValidationException alerts
     * @throws TooManyAttempts saved_searches
     */
    public function update(Request $request, string $id): SavedSearchResource
    {
        $data = $request->validate([
            'alerts' => ['required', Rule::in([SavedSearch::DAILY, SavedSearch::OFF])],
        ]);
        $this->limits->hit('saved_searches', $request);
        $search = $this->searches->find(self::member($request), $id) ?? throw new ApiException('not_found', 'errors.not_found', 404);

        return new SavedSearchResource($this->searches->alerts($search, $data['alerts'] === SavedSearch::DAILY));
    }

    /**
     * Notes that the member opened the saved search from their list. A saved search unused for 12
     * months (not opened, changed or sent as an alert) is removed (K-4-19). 204, also when it was
     * not there.
     */
    public function opened(Request $request, string $id): Response
    {
        $search = $this->searches->find(self::member($request), $id);
        if ($search !== null) {
            $this->searches->opened($search);
        }

        return response()->noContent();
    }

    /**
     * Removes a saved search and its alert. 204, also when it was not there.
     *
     * @throws TooManyAttempts saved_searches
     */
    public function destroy(Request $request, string $id): Response
    {
        $this->limits->hit('saved_searches', $request);
        $search = $this->searches->find(self::member($request), $id);
        if ($search !== null) {
            $this->searches->remove($search);
        }

        return response()->noContent();
    }

    private static function member(Request $request): int
    {
        return (int) $request->user()?->getAuthIdentifier();
    }
}
