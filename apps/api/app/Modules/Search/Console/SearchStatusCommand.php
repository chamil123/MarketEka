<?php

declare(strict_types=1);

namespace App\Modules\Search\Console;

use App\Modules\Search\Contracts\SearchIndex;
use Illuminate\Console\Command;

/** The search index at a glance (K-3-02): engine, documents against live ads, waiting changes, lag. */
final class SearchStatusCommand extends Command
{
    protected $signature = 'search:status';

    protected $description = 'Show the search index: engine, documents, waiting changes and lag (K-3-02)';

    public function handle(SearchIndex $index): int
    {
        $status = $index->status();
        $rows = [
            'Engine' => $status->engine.($status->available ? '' : ' (not reachable)'),
            'Index' => $status->index,
            'Ads in the index' => $status->documents === null ? '–' : (string) $status->documents,
            'Ads search may show' => (string) $status->liveAds,
            'Changes waiting' => (string) $status->waiting,
            'Lag' => $status->lagSeconds.' s'.($status->lagging() ? ' (over the alert threshold)' : ''),
            'Rebuild running' => $status->rebuilding ? 'yes' : 'no',
            'Last sync' => $status->lastSyncAt?->toIso8601ZuluString() ?? '–',
        ];
        foreach ($rows as $label => $value) {
            $this->components->twoColumnDetail($label, $value);
        }

        return $status->lagging() ? self::FAILURE : self::SUCCESS;
    }
}
