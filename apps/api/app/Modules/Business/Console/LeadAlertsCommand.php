<?php

declare(strict_types=1);

namespace App\Modules\Business\Console;

use App\Modules\Business\Actions\LeadInbox;
use Illuminate\Console\Command;

/**
 * Tells a business's team of the buyers waiting longer than `members.leads.unanswered_minutes` for
 * an answer (K-5-04), once per wait. Scheduled every 5 minutes; safe to run again at any time.
 */
final class LeadAlertsCommand extends Command
{
    protected $signature = 'business:lead-alerts';

    protected $description = 'Tell business teams of buyers waiting too long for an answer, once per wait';

    public function handle(LeadInbox $leads): int
    {
        $this->info($leads->alertUnanswered().' leads');

        return self::SUCCESS;
    }
}
