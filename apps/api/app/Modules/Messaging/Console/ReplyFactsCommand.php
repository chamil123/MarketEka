<?php

declare(strict_types=1);

namespace App\Modules\Messaging\Console;

use App\Modules\Identity\Contracts\TrustFacts;
use App\Modules\Messaging\Actions\ReplyStats;
use Illuminate\Console\Command;

/**
 * Computes how every seller answers buyers and records it with their trust facts (K-4-09).
 * Scheduled every night; safe to run again at any time.
 */
final class ReplyFactsCommand extends Command
{
    protected $signature = 'messaging:reply-facts';

    protected $description = 'Compute how each seller answers buyers (reply rate and usual time), for their trust facts';

    public function handle(ReplyStats $stats, TrustFacts $facts): int
    {
        $replies = $stats->compute();
        $facts->recordReplies($replies);
        $this->info(count($replies).' members');

        return self::SUCCESS;
    }
}
