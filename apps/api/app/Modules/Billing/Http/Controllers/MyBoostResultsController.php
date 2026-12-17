<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Controllers;

use App\Modules\Billing\Actions\BoostResults;
use App\Modules\Billing\Actions\Checkout;
use App\Shared\Http\ApiException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * What each boost of one of the member's ads did (K-5-08, BIZ-04): its figures on the days it ran
 * and on as many days just before, so the seller sees what the money bought. Shown whatever the
 * checkout switch says: a boost staff gave has results too.
 */
final readonly class MyBoostResultsController
{
    public function __construct(
        private Checkout $checkout,
        private BoostResults $results,
    ) {}

    /**
     * The ad's boosts that have begun, the latest first. `days`: how many days each figure covers
     * (the days it ran, up to today while it runs); `before`: the same number of days just before
     * it began. A contact is a number shown, a WhatsApp opened or a chat.
     *
     * @throws ApiException not_found (404): not the member's ad
     */
    public function __invoke(Request $request, string $id): JsonResponse
    {
        $ad = $this->checkout->ownAd((int) $request->user()?->getAuthIdentifier(), $id);

        return response()->json([
            /** @var list<array{product: string, name: string, placement: 'bump'|'top'|'urgent'|'featured', starts_at: string, ends_at: string, running: bool, days: int, before: array{views: int, reveals: int, whatsapp: int, chats: int, saves: int, contacts: int}, during: array{views: int, reveals: int, whatsapp: int, chats: int, saves: int, contacts: int}}> The latest first; `running`: still running, counted up to today. */
            'data' => $this->results->of($ad->listingId),
        ]);
    }
}
