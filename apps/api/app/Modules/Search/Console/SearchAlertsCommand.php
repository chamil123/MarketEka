<?php

declare(strict_types=1);

namespace App\Modules\Search\Console;

use App\Modules\Search\Actions\SearchAlerts;
use Illuminate\Console\Command;

/**
 * Sends the saved searches' daily digests (K-4-12). Scheduled each morning in Sri Lanka; safe to
 * run again: a search told in the last `search.saved.alert_hours` hours waits for the next run.
 */
final class SearchAlertsCommand extends Command
{
    protected $signature = 'search:alerts';

    protected $description = 'Tell members of the new ads that match their saved searches (one digest a day each)';

    public function handle(SearchAlerts $alerts): int
    {
        $this->info($alerts->run().' digests sent');

        return self::SUCCESS;
    }
}
