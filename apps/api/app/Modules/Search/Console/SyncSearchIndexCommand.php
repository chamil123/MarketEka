<?php

declare(strict_types=1);

namespace App\Modules\Search\Console;

use App\Modules\Search\Actions\Indexer;
use App\Modules\Search\Actions\IndexHealth;
use App\Modules\Search\Contracts\SearchUnavailable;
use App\Shared\Monitoring\Alerts;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/**
 * Every minute (K-3-02): applies the changes still waiting (the job after each change does it
 * first; this catches what failed), then checks the lag. When the oldest waiting change is older
 * than `search.lag.alert_seconds`, or the engine cannot be reached, it raises an alert (K-1-05),
 * checked at most once in 15 minutes.
 */
final class SyncSearchIndexCommand extends Command
{
    protected $signature = 'search:sync';

    protected $description = 'Apply waiting ad changes to the search index and alert on lag (K-3-02)';

    private const int ALERT_EVERY_SECONDS = 900;

    public function handle(Indexer $indexer, IndexHealth $health, Alerts $alerts): int
    {
        if (! Indexer::enabled()) {
            $this->components->info('Search is off (SEARCH_ENGINE=null).');

            return self::SUCCESS;
        }

        $error = null;
        try {
            $this->components->info('Ads applied: '.$indexer->sync());
        } catch (SearchUnavailable $e) {
            $error = $e->getMessage();
            $this->components->error($error);
        }

        ['waiting' => $waiting, 'seconds' => $lag] = $health->lag();
        $lagging = $lag > (int) config('search.lag.alert_seconds');
        if (($error !== null || $lagging) && Cache::add('search:lag_alerted', true, self::ALERT_EVERY_SECONDS)) {
            $alerts->raise('search_lag', 'Search index is behind the ads', [
                'lag_seconds' => $lag,
                'waiting' => $waiting,
                'rebuilding' => Cache::has(Indexer::REBUILDING),
                'error' => $error,
            ]);
        }

        return $error === null ? self::SUCCESS : self::FAILURE;
    }
}
