<?php

declare(strict_types=1);

namespace App\Modules\Search\Http\Controllers;

use App\Modules\Search\Actions\ViewedAds;
use App\Modules\Search\Http\Resources\ViewedAdResource;
use App\Shared\Http\ApiException;
use App\Shared\I18n\Locale;
use App\Shared\Limits\Limits;
use App\Shared\Limits\TooManyAttempts;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

/**
 * Recently viewed ads (K-4-15, SRC-10; 09 §5.8): a member's are kept here, the latest first, at
 * most `search.recently_viewed.max` for the period `recently_viewed` (config/retention.php). A guest's stay on
 * their device (`GET /ads/cards` draws them) and join these when they sign in. Changes count
 * against `recently_viewed` (config/limits.php).
 */
final class RecentlyViewedController
{
    public function __construct(
        private readonly ViewedAds $viewed,
        private readonly Limits $limits,
    ) {}

    /**
     * The member's recently viewed ads, the latest first, each as it is now. An ad whose page can
     * no longer be opened is left out.
     */
    public function index(Request $request): JsonResponse
    {
        return response()->json([
            /** @var list<ViewedAdResource> */
            'data' => ViewedAdResource::collection($this->viewed->list(self::member($request), Locale::current()))->resolve($request),
        ]);
    }

    /**
     * Records that the member opened an ad's page now. 204; the member's own ad is not recorded.
     *
     * @throws ApiException not_found (its page cannot be opened)
     * @throws TooManyAttempts recently_viewed
     */
    public function store(Request $request, string $id): Response
    {
        $this->limits->hit('recently_viewed', $request);
        $this->viewed->record(self::member($request), $id);

        return response()->noContent();
    }

    /**
     * Adds the ads viewed on this device before the member signed in, then the device forgets
     * them. 204. Ads no longer shown, or viewed too long ago, are left out without an error.
     *
     * @throws ValidationException views
     * @throws TooManyAttempts recently_viewed
     */
    public function merge(Request $request): Response
    {
        $data = $request->validate([
            'views' => ['required', 'array', 'max:'.ViewedAds::max()],
            // An ad's public id.
            'views.*.id' => ['required', 'string', 'regex:/^[0-9A-Za-z]{26}$/'],
            // When it was viewed on the device (ISO 8601).
            'views.*.viewed_at' => ['required', 'date'],
        ]);
        $this->limits->hit('recently_viewed', $request);

        $views = [];
        foreach ((array) $data['views'] as $view) {
            $views[] = ['id' => (string) $view['id'], 'viewed_at' => CarbonImmutable::parse((string) $view['viewed_at'])->utc()];
        }
        $this->viewed->merge(self::member($request), $views);

        return response()->noContent();
    }

    /**
     * Empties the member's recently viewed ads. 204.
     *
     * @throws TooManyAttempts recently_viewed
     */
    public function clear(Request $request): Response
    {
        $this->limits->hit('recently_viewed', $request);
        $this->viewed->clear(self::member($request));

        return response()->noContent();
    }

    /**
     * Takes one ad off the member's list. 204, also when it was not in the list.
     *
     * @throws TooManyAttempts recently_viewed
     */
    public function forget(Request $request, string $id): Response
    {
        $this->limits->hit('recently_viewed', $request);
        $this->viewed->forget(self::member($request), $id);

        return response()->noContent();
    }

    /**
     * The cards of the ads a guest viewed, kept on their device (K-4-15), in the order asked; an
     * ad whose page can no longer be opened is left out. The same for everyone who asks.
     *
     * @throws ValidationException ids
     */
    public function cards(Request $request): JsonResponse
    {
        $data = $request->validate([
            // Public ids, comma-separated: at most `search.recently_viewed.max`.
            'ids' => ['required', 'string', 'regex:/^[0-9A-Za-z]{26}(,[0-9A-Za-z]{26})*$/', 'max:'.(ViewedAds::max() * 27)],
        ]);
        $cards = $this->viewed->cardsOf(explode(',', (string) $data['ids']), Locale::current());

        return response()->json([
            /** @var list<ViewedAdResource> */
            'data' => ViewedAdResource::collection($cards)->resolve($request),
        ]);
    }

    private static function member(Request $request): int
    {
        return (int) $request->user()?->getAuthIdentifier();
    }
}
