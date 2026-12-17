<?php

declare(strict_types=1);

namespace App\Modules\AI\Listeners;

use App\Modules\AI\Actions\BuildLabels;
use App\Modules\AI\Actions\DraftSuggestionState;
use App\Modules\AI\Jobs\SuggestDraftValues;
use App\Modules\Catalogue\Contracts\AttributeRules;
use App\Modules\Listings\Contracts\Drafts;
use App\Modules\Listings\Events\DraftPhotoReady;
use Throwable;

/**
 * A photo of a draft is ready: queue one reading of its photos (D29), if the flags are on, the
 * draft is a new ad, and its category has fields a photo can show. The first photo of a burst
 * queues the run, delayed so the others are ready by then; the rest of the burst queue nothing.
 */
final readonly class QueueSuggestions
{
    public function __construct(
        private DraftSuggestionState $state,
        private Drafts $drafts,
        private AttributeRules $rules,
        private BuildLabels $labels,
    ) {}

    public function handle(DraftPhotoReady $event): void
    {
        if (! $this->state->on()) {
            return;
        }
        $draft = $this->drafts->find($event->draftPublicId);
        $form = $draft === null ? null : $this->rules->formOf($draft->categoryId);
        if ($draft === null || ! $draft->isNew || $form === null || $this->labels->for($form) === []) {
            return;
        }
        if (! $this->state->claimRun($event->draftPublicId)) {
            return;
        }

        $this->state->markPending($event->draftPublicId);
        try {
            SuggestDraftValues::dispatch($event->draftPublicId)
                ->onConnection(config('ai.suggestions.connection'))
                ->onQueue((string) config('ai.suggestions.queue', 'ai'))
                ->delay((int) config('ai.suggestions.delay_seconds', 15));
        } catch (Throwable $error) {
            // On a "sync" queue the run happens here, inside the photo's own processing: a photo
            // reader that is down must never fail the photo. The seller fills the form as without AI.
            $this->state->finished($event->draftPublicId);
            report($error);
        }
    }
}
