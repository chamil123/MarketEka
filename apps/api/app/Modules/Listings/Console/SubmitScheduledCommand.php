<?php

declare(strict_types=1);

namespace App\Modules\Listings\Console;

use App\Modules\Listings\Actions\ScheduledDrafts;
use Illuminate\Console\Command;

/** Sends for review the drafts whose seller chose to post them later (K-5-07, LST-11), every minute. */
final class SubmitScheduledCommand extends Command
{
    protected $signature = 'listings:submit-scheduled';

    protected $description = 'Send for review the drafts whose chosen time has come';

    public function handle(ScheduledDrafts $drafts): int
    {
        $this->info("Sent: {$drafts->sendDue()}");

        return self::SUCCESS;
    }
}
