<?php

declare(strict_types=1);

namespace App\Modules\AI\Listeners;

use App\Modules\AI\Models\AiResult;
use App\Modules\Listings\Events\DraftDetailsSaved;

/**
 * What the seller did with each suggestion, once they saved the details (10 §9 rule 6): kept it
 * (accepted), chose something else (edited), or left the field empty (rejected). A later save
 * replaces the earlier count. The run as a whole: accepted when every suggestion was kept,
 * rejected when none was, edited otherwise.
 */
final class RecordOutcome
{
    public function handle(DraftDetailsSaved $event): void
    {
        $result = AiResult::latestForDraft($event->draftPublicId);
        $fields = $result?->output['fields'] ?? [];
        if ($result === null || $fields === []) {
            return;
        }

        $outcome = [];
        foreach ($fields as $key => $suggestion) {
            $saved = $event->values[$key] ?? null;
            $outcome[$key] = match (true) {
                $saved === null || $saved === '' || $saved === [] => 'rejected',
                (string) (is_scalar($saved) ? $saved : '') === $suggestion['value'] => 'accepted',
                default => 'edited',
            };
        }
        $kept = count(array_filter($outcome, static fn (string $what): bool => $what === 'accepted'));

        $result->output = [...$result->output, 'outcome' => $outcome];
        $result->human_outcome = match ($kept) {
            count($outcome) => 'accepted',
            0 => 'rejected',
            default => 'edited',
        };
        $result->save();
    }
}
