<?php

declare(strict_types=1);

namespace App\Modules\Search\Listeners;

use App\Modules\Catalogue\Events\SynonymsChanged;
use App\Modules\Search\Actions\Indexer;
use App\Modules\Search\Actions\IndexLayout;
use App\Modules\Search\Contracts\SearchUnavailable;
use App\Modules\Search\Engine\SearchEngine;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Log;

/**
 * Gives the engine the dictionary when staff change it, or an import loads it (K-3-04). Only the
 * synonyms setting changes: the documents stay, so searches use it as soon as the engine has
 * applied it. Queued, so a save in the back office does not wait for the engine. If the engine
 * cannot be reached, the next rebuild carries the dictionary.
 */
final class PushSynonyms implements ShouldQueue
{
    public function __construct(
        private readonly SearchEngine $engine,
        private readonly IndexLayout $layout,
    ) {}

    public function handle(SynonymsChanged $event): void
    {
        if (! Indexer::enabled()) {
            return;
        }
        try {
            $index = $this->layout->live();
            if ($this->engine->exists($index)) {
                $this->engine->configure($index, ['synonyms' => $this->layout->synonyms()]);
            }
        } catch (SearchUnavailable $e) {
            Log::warning('Search synonyms not sent to the engine; the next rebuild carries them', ['error' => $e->getMessage()]);
        }
    }
}
