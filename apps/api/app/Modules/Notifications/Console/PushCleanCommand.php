<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Console;

use App\Modules\Notifications\Actions\PushDevices;
use Illuminate\Console\Command;

/**
 * Removes the push subscriptions of devices no longer signed in (K-4-13), daily. Those a push
 * service dropped, or that keep failing, go when a push is tried.
 */
final class PushCleanCommand extends Command
{
    protected $signature = 'notifications:push-clean';

    protected $description = 'Remove web push subscriptions of devices that are signed out';

    public function handle(PushDevices $push): int
    {
        $this->info('Removed '.$push->clean().' push subscriptions of signed-out devices.');

        return self::SUCCESS;
    }
}
