<?php

declare(strict_types=1);

namespace App\Modules\Billing\Console;

use App\Modules\Billing\Actions\FairDelivery;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/**
 * Starts the boosts whose time has come and closes the ones that ended (K-6-01), every five
 * minutes, under the fair-delivery rule (K-6-08): a boost whose ad is off the site waits, runs
 * again when the ad is back, and is given back when it waited too long.
 */
final class RunPromotionsCommand extends Command
{
    protected $signature = 'billing:promotions';

    protected $description = 'Start boosts that are due, close those that ended, and deliver the rest as sold';

    public function handle(FairDelivery $fair): int
    {
        $counts = $fair->run(CarbonImmutable::now());
        $this->info("{$counts['started']} boosts started, {$counts['ended']} ended, {$counts['waiting']} waiting, {$counts['restarted']} running again, {$counts['refunded']} given back.");

        return self::SUCCESS;
    }
}
