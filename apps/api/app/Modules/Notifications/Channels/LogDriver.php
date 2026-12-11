<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Channels;

use App\Shared\Messaging\Channel;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Writes the message to the application log instead of sending it: for local work, and until a
 * gateway is contracted. Never use it in production, where the log must not hold codes (12).
 */
final class LogDriver implements ChannelDriver
{
    public function name(): string
    {
        return 'log';
    }

    public function deliver(Channel $channel, string $destination, string $text): string
    {
        Log::info("[{$channel->value} to {$destination}] {$text}");

        return 'log-'.Str::ulid();
    }
}
