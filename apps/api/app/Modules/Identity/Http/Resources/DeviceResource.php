<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Resources;

use App\Modules\Identity\Actions\MemberSessions;
use App\Modules\Identity\Models\MemberSession;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One of the member's signed-in devices (K-1-14), for "Devices" in their account.
 *
 * @mixin MemberSession
 */
final class DeviceResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var MemberSession $session */
        $session = $this->resource;
        $current = $request->attributes->get(MemberSessions::ATTRIBUTE);

        return [
            'id' => (string) $session->public_id,
            // web (a browser) or app.
            'kind' => $session->kind,
            // "Chrome · Android", or the app's name; null when the device could not be recognised.
            'device' => $session->device_label === '' ? null : (string) $session->device_label,
            // The address it last used, for the member to recognise it.
            'ip' => $session->ip === null ? null : (string) $session->ip,
            'signed_in_at' => $session->created_at->toIso8601ZuluString(),
            'last_active_at' => $session->last_active_at->toIso8601ZuluString(),
            // The device making this request: it signs out with POST /auth/logout.
            'current' => $current instanceof MemberSession && $current->id === $session->id,
        ];
    }
}
