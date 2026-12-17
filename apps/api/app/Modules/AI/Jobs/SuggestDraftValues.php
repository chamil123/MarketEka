<?php

declare(strict_types=1);

namespace App\Modules\AI\Jobs;

use App\Modules\AI\Actions\BuildLabels;
use App\Modules\AI\Actions\ChooseSuggestions;
use App\Modules\AI\Actions\DraftSuggestionState;
use App\Modules\AI\Actions\VisionClient;
use App\Modules\AI\Models\AiResult;
use App\Modules\Catalogue\Contracts\AttributeRules;
use App\Modules\Listings\Contracts\Drafts;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Reads a new draft's photos and writes what they suggest (D29): the fields with a photo sentence,
 * scored by our own photo reader, chosen by ChooseSuggestions, with what follows from them. One
 * AiResult a run; a run that finds nothing writes an empty one, so the website stops waiting. The
 * seller's values are never changed here: the website offers the suggestions, the seller saves them.
 */
final class SuggestDraftValues implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 2;

    // Above the photo reader's own limit (ai.service.timeout, 60 s), below the queue's retry_after (90 s).
    public int $timeout = 75;

    public function __construct(public readonly string $draftPublicId) {}

    public function handle(Drafts $drafts, AttributeRules $rules, BuildLabels $labels, VisionClient $vision, DraftSuggestionState $state): void
    {
        $id = $this->draftPublicId;
        $draft = $drafts->find($id);
        $form = $draft === null ? null : $rules->formOf($draft->categoryId);
        if ($draft === null || ! $draft->isNew || $form === null || ! $state->on()) {
            $state->finished($id);

            return;
        }

        $sets = $labels->for($form);
        $photos = $drafts->readyThumbnails($id, (int) config('ai.suggestions.max_photos', 4));
        if ($sets === [] || $photos === []) {
            $state->finished($id);

            return;
        }

        $answer = $vision->classify($sets, $photos);
        // The values as they are now: the seller may have typed while the photos were read.
        $given = $drafts->find($id)->values ?? $draft->values;
        $fields = ChooseSuggestions::fromConfig()->choose($form, $sets, $answer['fields'], $given);
        $scores = array_filter(array_map(static fn (array $field): ?float => $field['score'] ?? null, $fields), is_float(...));

        AiResult::query()->create([
            'subject_type' => AiResult::SUBJECT_DRAFT,
            'subject_id' => $id,
            'task' => AiResult::TASK_DRAFT,
            'model' => mb_substr($answer['model'], 0, 64),
            'output' => ['photos' => count($photos), 'fields' => $fields],
            'confidence' => $scores === [] ? null : round(array_sum($scores) / count($scores), 4),
        ]);
        $state->finished($id);
    }

    public function failed(?Throwable $error): void
    {
        app(DraftSuggestionState::class)->finished($this->draftPublicId);
        // The seller fills the form as without AI; the log says why, without the photos.
        Log::warning('Suggestions from photos failed', ['draft' => $this->draftPublicId, 'error' => $error?->getMessage()]);
    }
}
