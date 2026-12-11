<?php

declare(strict_types=1);

namespace App\Modules\Listings\Http\Controllers;

use App\Modules\Listings\Actions\Stats\AdViews;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;

/**
 * The website reports that an ad's page was shown (K-4-16), for its seller's figures. Counted
 * against `ad_views`.
 */
final class AdViewController
{
    public function __construct(private readonly AdViews $views) {}

    /**
     * Counts a view of a live ad's page, once a visitor a day; the seller's own and robots' are not
     * counted. 204 whatever is counted: the page never waits on it.
     *
     * @unauthenticated
     */
    public function __invoke(Request $request, string $id): Response
    {
        $viewer = Auth::user();
        $this->views->record($id, $viewer === null ? null : (int) $viewer->getAuthIdentifier(), $request);

        return response()->noContent();
    }
}
