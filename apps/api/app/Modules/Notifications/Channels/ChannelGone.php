<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Channels;

/**
 * The address no longer exists, so trying again is pointless: a push subscription the browser
 * dropped or the push service expired (404, 410). The sender removes it (K-4-13).
 */
final class ChannelGone extends ChannelFailed {}
