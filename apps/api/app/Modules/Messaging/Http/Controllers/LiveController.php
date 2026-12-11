<?php

declare(strict_types=1);

namespace App\Modules\Messaging\Http\Controllers;

use App\Modules\Identity\Contracts\Members;
use App\Modules\Messaging\Broadcasting\ChatChannel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class LiveController
{
    public function __construct(private readonly Members $members) {}

    /**
     * Where the member's chat is delivered live (K-4-01 part 2): the WebSocket server (Reverb, which
     * speaks the Pusher protocol), its public key, and the member's private channel. The channel is
     * joined through POST /broadcasting/auth with the same session. Each event on it,
     * `conversation.changed`, says which conversation changed (`conversation`) and how (`what`:
     * message or read); ask for the conversation again to see it.
     *
     * `data` is null when live delivery is off: ask again every few seconds instead.
     */
    public function show(Request $request): JsonResponse
    {
        $member = $this->members->find((int) $request->user()?->getAuthIdentifier());
        $key = config('broadcasting.connections.reverb.key');
        $host = config('chat.live.host');
        if ($member === null || config('broadcasting.default') !== 'reverb' || ! is_string($key) || $key === '' || ! is_string($host) || $host === '') {
            return response()->json(['data' => null]);
        }

        return response()->json(['data' => [
            // The Reverb application's public key (not its secret).
            'key' => $key,
            'host' => $host,
            'port' => (int) config('chat.live.port'),
            // https: a secure WebSocket (wss); http: a plain one, for local development.
            'scheme' => config('chat.live.scheme') === 'http' ? 'http' : 'https',
            // The private channel's name, without Pusher's "private-" prefix.
            'channel' => ChatChannel::name($member->publicId),
        ]]);
    }
}
