<?php

declare(strict_types=1);

namespace App\Modules\Search\Http\Controllers;

use App\Modules\Listings\Contracts\AdCard;
use App\Modules\Search\Actions\Favourites;
use App\Modules\Search\Http\Resources\SavedAdResource;
use App\Shared\Http\ApiException;
use App\Shared\I18n\Locale;
use App\Shared\Limits\Limits;
use App\Shared\Limits\TooManyAttempts;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

/**
 * A member's saved ads (K-4-11, BUY-01): the heart on an ad's card and page, and their list at
 * /{lang}/favourites. Saving and removing count against `favourites` (config/limits.php).
 */
final class FavouritesController
{
    public function __construct(
        private readonly Favourites $favourites,
        private readonly Limits $limits,
    ) {}

    /**
     * One page of the member's saved ads, the newest saved first, each as it is now: `available`
     * (on the site), `shown` (its page can still be opened: live, or sold or ended lately). An ad
     * deleted for good is left out. `price_was` is what a cheaper ad cost when the member saved it
     * (K-5-16).
     *
     * @throws ValidationException page
     */
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            // From 1.
            'page' => ['sometimes', 'integer', 'min:1', 'max:1000'],
        ]);
        $page = (int) ($data['page'] ?? 1);
        $perPage = max(1, (int) config('search.favourites.per_page'));
        ['cards' => $cards, 'total' => $total, 'known' => $known] = $this->favourites->page(self::member($request), $page, $perPage, Locale::current());

        return response()->json([
            'data' => [
                'total' => $total,
                'page' => $page,
                'per_page' => (int) $perPage,
                'last_page' => (int) max(1, ceil($total / $perPage)),
                /** @var list<SavedAdResource> */
                'ads' => SavedAdResource::collection(array_map(static fn (AdCard $card): array => ['card' => $card, 'was' => $known[$card->publicId] ?? null], $cards))->resolve($request),
            ],
        ]);
    }

    /**
     * The public ids of every ad the member saved, for the hearts of the page they are on.
     */
    public function ids(Request $request): JsonResponse
    {
        return response()->json([
            /** @var list<string> The newest saved first. */
            'data' => $this->favourites->ids(self::member($request)),
        ]);
    }

    /**
     * Saves an ad on the site. 204; saving it again changes nothing.
     *
     * @throws ApiException not_found (not on the site), favourites_full (409: at most `search.favourites.max`)
     * @throws TooManyAttempts favourites
     */
    public function store(Request $request, string $id): Response
    {
        $this->limits->hit('favourites', $request);
        $this->favourites->save(self::member($request), $id);

        return response()->noContent();
    }

    /**
     * Removes an ad from the member's saved ads. 204, also when it was not there.
     *
     * @throws TooManyAttempts favourites
     */
    public function destroy(Request $request, string $id): Response
    {
        $this->limits->hit('favourites', $request);
        $this->favourites->remove(self::member($request), $id);

        return response()->noContent();
    }

    private static function member(Request $request): int
    {
        return (int) $request->user()?->getAuthIdentifier();
    }
}
