<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Channels;

use App\Shared\Messaging\Channel;

/**
 * Hands one rendered message to a provider. Returns the provider's reference, or throws
 * ChannelFailed when the provider refuses or cannot be reached.
 */
interface ChannelDriver
{
    public function name(): string;

    /**
     * @throws ChannelFailed
     */
    public function deliver(Channel $channel, string $destination, string $text): ?string;
}
