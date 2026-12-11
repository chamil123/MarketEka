<?php

declare(strict_types=1);

namespace App\Modules\Trust\Console;

use App\Modules\Trust\Contracts\Sanctions;
use Illuminate\Console\Command;

/**
 * Ends the suspensions whose date has come (K-2-21), so their accounts are active and their ads
 * back on the site, and the blocks from 5 strikes that held the ads off the site. Scheduled every
 * 15 minutes. Any other block on new ads needs no job: it is a date the posting checks read.
 */
final class EndSanctionsCommand extends Command
{
    protected $signature = 'trust:end-sanctions';

    protected $description = 'End suspensions, and blocks that hold ads, whose end date has passed (K-2-21)';

    public function handle(Sanctions $sanctions): int
    {
        $this->components->info('Sanctions ended: '.$sanctions->endExpired());

        return self::SUCCESS;
    }
}
