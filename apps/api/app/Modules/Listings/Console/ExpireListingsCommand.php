<?php

declare(strict_types=1);

namespace App\Modules\Listings\Console;

use App\Modules\Listings\Contracts\ListingLifecycle;
use Illuminate\Console\Command;

/** Ends the ads whose time is up (BR3), every 15 minutes. Sellers renew them for free. */
final class ExpireListingsCommand extends Command
{
    protected $signature = 'listings:expire';

    protected $description = 'Expire live and paused ads whose time is up';

    public function handle(ListingLifecycle $lifecycle): int
    {
        $this->info("Expired: {$lifecycle->expireDue()}");

        return self::SUCCESS;
    }
}
