<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Controllers;

use App\Modules\Billing\Contracts\CreditData;
use App\Modules\Billing\Contracts\Credits;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The member's free boosts (K-6-10): what they can still use, the soonest to expire first. Spent
 * at checkout instead of paying (K-6-07). Empty when they have none.
 */
final class MyCreditsController
{
    /** The member's free boosts that can still be used. */
    public function __invoke(Request $request, Credits $credits): JsonResponse
    {
        return response()->json([
            'data' => array_map(static fn (CreditData $credit): array => [
                'id' => $credit->publicId,
                // The boost it pays for: "bump", "urgent_7d".
                'product' => $credit->productCode,
                // Its name in the request's language.
                'name' => $credit->productName,
                // How many are left of this grant.
                'left' => $credit->left,
                // Usable until (UTC).
                'expires_at' => $credit->expiresAt->toIso8601ZuluString(),
                /** @var 'launch'|'staff' */
                'source' => $credit->source,
            ], $credits->available((int) $request->user()?->getAuthIdentifier())),
        ]);
    }
}
