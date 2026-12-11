<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Channels;

use App\Shared\Messaging\Channel;

/**
 * Keeps messages in memory, for tests: ArrayDriver::$sent, ArrayDriver::$failing to make a
 * channel fail as a provider would, and ArrayDriver::$gone for destinations that no longer exist
 * (a push subscription its browser dropped).
 */
final class ArrayDriver implements ChannelDriver
{
    /** @var list<array{channel: string, destination: string, text: string}> */
    public static array $sent = [];

    /** @var list<string> channel values that fail */
    public static array $failing = [];

    /** @var list<string> destinations that are gone */
    public static array $gone = [];

    public static function reset(): void
    {
        self::$sent = [];
        self::$failing = [];
        self::$gone = [];
    }

    public function name(): string
    {
        return 'array';
    }

    public function deliver(Channel $channel, string $destination, string $text): string
    {
        if (in_array($destination, self::$gone, true)) {
            throw new ChannelGone("{$destination} is gone (test)");
        }
        if (in_array($channel->value, self::$failing, true)) {
            throw new ChannelFailed("{$channel->value} is failing (test)");
        }
        self::$sent[] = ['channel' => $channel->value, 'destination' => $destination, 'text' => $text];

        return 'array-'.count(self::$sent);
    }
}
