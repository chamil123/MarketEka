<?php

declare(strict_types=1);

namespace App\Modules\Business\Http\Resources;

use App\Modules\Listings\Contracts\TeamAdOutcome;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * What became of one ad in a change of many (K-5-05): done, with its status and price now; or not,
 * with the reason in the request's language.
 */
final class TeamAdOutcomeResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var TeamAdOutcome $outcome */
        $outcome = $this->resource;

        return [
            // The ad's id, as sent.
            'id' => $outcome->publicId,
            /** @var bool */
            'done' => $outcome->done,
            /** @var bool Something changed: false when the ad already had that price. */
            'changed' => $outcome->changed,
            /** @var 'pending_review'|'live'|'returned'|'paused'|'sold'|'expired'|'removed'|null Its status now, when done. */
            'status' => $outcome->status?->value,
            /** @var array{amount_minor: int, currency: string}|null Its price now, when done and it has one. */
            'price' => $outcome->done && $outcome->priceMinor !== null ? ['amount_minor' => $outcome->priceMinor, 'currency' => (string) $outcome->currency] : null,
            /** @var array{code: string, message: string}|null Why it was not done: not_found, listing_move_not_allowed, price_not_changeable, price_required, price_unreadable or price_unusual (confirm the price and send it again), with a sentence to show. */
            'error' => $outcome->done ? null : ['code' => (string) $outcome->error, 'message' => (string) $outcome->message],
        ];
    }
}
