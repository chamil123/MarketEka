<?php

declare(strict_types=1);

namespace App\Modules\Listings\Console;

use App\Modules\Listings\Actions\EndingReminders;
use Illuminate\Console\Command;

/** Reminds sellers that their ads end soon (K-2-15, FR-L6). Scheduled hourly. */
final class RemindEndingListingsCommand extends Command
{
    protected $signature = 'listings:remind';

    protected $description = 'Remind sellers 5 days and 1 day before their ads end (K-2-15)';

    public function handle(EndingReminders $reminders): int
    {
        $this->components->info('Reminders sent: '.$reminders->send());

        return self::SUCCESS;
    }
}
