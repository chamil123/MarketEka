<?php

declare(strict_types=1);

namespace App\Modules\Trust\Http\Resources;

use App\Modules\Trust\Contracts\AppealStatus;
use App\Modules\Trust\Contracts\SellerAppeal;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The appeal of one of the member's ads (K-2-19): whether they may appeal its last return or
 * removal now and until when, or the appeal they sent and what the second staff member answered.
 *
 * @mixin SellerAppeal
 */
final class AppealResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var SellerAppeal $state */
        $state = $this->resource;

        return [
            // The last decision can be appealed now: one appeal, before `until`.
            'can_appeal' => (bool) $state->canAppeal,
            // The last moment to appeal (UTC), while one can be sent.
            'until' => $state->until?->toIso8601ZuluString(),
            /** @var 'none'|'rule'|'expired'|null Why there is nothing to appeal: none (no return or removal stands), rule (its rule is not appealed this way), expired (the days are over). */
            'closed_because' => $state->closedBecause,
            /** @var array{status: AppealStatus, text: string, sent_at: string, decided_at: string|null, outcome_note: string|null}|null The appeal sent: open (waiting for a different staff member), upheld (the decision stands; `outcome_note` says why), overturned (the ad went live), withdrawn (the ad changed first). */
            'appeal' => $state->status === null ? null : [
                'status' => $state->status,
                'text' => (string) $state->text,
                'sent_at' => $state->sentAt?->toIso8601ZuluString() ?? '',
                'decided_at' => $state->decidedAt?->toIso8601ZuluString(),
                'outcome_note' => $state->outcomeNote,
            ],
        ];
    }
}
