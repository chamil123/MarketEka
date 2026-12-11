<?php

declare(strict_types=1);

namespace App\Modules\Messaging\Http\Controllers;

use App\Shared\Http\ApiException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Broadcast;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

final class BroadcastAuthController
{
    /**
     * Lets the member's WebSocket join their private chat channel (K-4-01 part 2): the Pusher
     * protocol's channel authorisation, signed with the Reverb application's secret. Only the
     * member's own channel, private-chat.{their id} (GET /me/chat/live gives it), is allowed;
     * anything else is 403.
     *
     * 404 when live delivery is off.
     *
     * @throws ApiException not_found
     */
    public function __invoke(Request $request): JsonResponse
    {
        $request->validate([
            // Given by the WebSocket server when the connection opened ("123.456").
            'socket_id' => ['required', 'string', 'regex:/^\d+\.\d+$/'],
            // A private channel only: chat has no presence or public channels.
            'channel_name' => ['required', 'string', 'max:200', 'regex:/^private-[0-9A-Za-z._-]+$/'],
        ]);
        if (config('broadcasting.default') !== 'reverb') {
            throw new ApiException('not_found', 'errors.not_found', 404);
        }
        $answer = Broadcast::auth($request);
        $auth = is_array($answer) && is_string($answer['auth'] ?? null) ? $answer['auth'] : throw new AccessDeniedHttpException;

        return response()->json(['auth' => $auth]);
    }
}
