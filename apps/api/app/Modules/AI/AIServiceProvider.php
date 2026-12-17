<?php

declare(strict_types=1);

namespace App\Modules\AI;

use App\Modules\AI\Actions\AIRetention;
use App\Modules\AI\Actions\StoredDraftSuggestions;
use App\Modules\AI\Console\SuggestionsReportCommand;
use App\Modules\AI\Contracts\DraftSuggestions;
use App\Modules\AI\Listeners\QueueSuggestions;
use App\Modules\AI\Listeners\RecordOutcome;
use App\Modules\Listings\Events\DraftDetailsSaved;
use App\Modules\Listings\Events\DraftPhotoReady;
use App\Shared\Modules\ModuleServiceProvider;
use App\Shared\Retention\RetentionTask;
use Illuminate\Support\Facades\Event;

/**
 * AI (R3, 10 §9). First: details suggested from a draft's photos by our own photo reader (D29),
 * behind the `ai` and `ai_suggestions` flags, with each run and what the seller did with it kept
 * in `ai_results`.
 */
final class AIServiceProvider extends ModuleServiceProvider
{
    /** @var array<class-string, class-string> */
    public array $singletons = [
        DraftSuggestions::class => StoredDraftSuggestions::class,
    ];

    public function register(): void
    {
        $this->app->tag([AIRetention::class], RetentionTask::TAG);
    }

    public function boot(): void
    {
        parent::boot();

        if ($this->app->runningInConsole()) {
            $this->commands([SuggestionsReportCommand::class]);
        }

        Event::listen(DraftPhotoReady::class, QueueSuggestions::class);
        Event::listen(DraftDetailsSaved::class, RecordOutcome::class);
    }
}
