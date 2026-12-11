<?php

declare(strict_types=1);

namespace App\Modules\Billing\Console;

use App\Modules\Billing\Actions\PlanReminders;
use Illuminate\Console\Command;

/** Tells businesses their plans end soon (K-6-09). Daily. */
final class PlanRemindersCommand extends Command
{
    protected $signature = 'billing:plan-reminders';

    protected $description = 'Remind businesses whose plans end soon';

    public function handle(PlanReminders $reminders): int
    {
        $this->info($reminders->send().' reminders sent.');

        return self::SUCCESS;
    }
}
