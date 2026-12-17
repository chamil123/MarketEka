<?php

declare(strict_types=1);

namespace App\Modules\AI\Actions;

use App\Modules\AI\Contracts\DraftSuggestions;
use App\Modules\AI\Contracts\DraftSuggestionsData;
use App\Modules\AI\Contracts\SuggestionStatus;
use App\Modules\AI\Models\AiResult;

/**
 * A run on its way wins over an older result: new photos were added, and a fuller answer comes
 * within seconds. A run that never finishes stops counting as pending after
 * `ai.suggestions.pending_seconds`.
 */
final readonly class StoredDraftSuggestions implements DraftSuggestions
{
    public function __construct(private DraftSuggestionState $state) {}

    public function forDraft(string $draftPublicId, bool $isNewAd): DraftSuggestionsData
    {
        if (! $isNewAd || ! $this->state->on()) {
            return new DraftSuggestionsData(SuggestionStatus::Off);
        }
        if ($this->state->pending($draftPublicId)) {
            return new DraftSuggestionsData(SuggestionStatus::Pending);
        }

        $result = AiResult::latestForDraft($draftPublicId);
        $fields = [];
        foreach ($result?->output['fields'] ?? [] as $key => $suggestion) {
            $fields[(string) $key] = ['value' => (string) $suggestion['value'], 'source' => (string) $suggestion['source']];
        }

        return $fields === []
            ? new DraftSuggestionsData(SuggestionStatus::None, (int) ($result?->output['photos'] ?? 0))
            : new DraftSuggestionsData(SuggestionStatus::Ready, (int) ($result->output['photos'] ?? 0), $fields);
    }
}
