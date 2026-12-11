<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Console;

use App\Modules\Notifications\Channels\WebPushCrypto;
use Illuminate\Console\Command;

/**
 * Makes a VAPID key pair for web push (K-4-13) and prints it for the server's settings. Nothing is
 * written: the private key belongs in the environment's secrets, never in the repository.
 */
final class PushKeysCommand extends Command
{
    protected $signature = 'notifications:push-keys';

    protected $description = 'Print a new VAPID key pair for web push (WEBPUSH_PUBLIC_KEY, WEBPUSH_PRIVATE_KEY)';

    public function handle(): int
    {
        $pair = WebPushCrypto::newKeyPair();
        $this->line('WEBPUSH_PUBLIC_KEY='.WebPushCrypto::base64url($pair['public']));
        $this->line('WEBPUSH_PRIVATE_KEY='.WebPushCrypto::base64url($pair['private']));
        $this->newLine();
        $this->comment('Keep the private key secret. Changing the pair later stops every device\'s alerts until it is turned on again.');

        return self::SUCCESS;
    }
}
