<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Controllers;

use App\Modules\Identity\Actions\MemberSessions;
use App\Modules\Identity\Http\Resources\DeviceResource;
use App\Modules\Identity\Models\User;
use App\Shared\Http\ApiException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

final class SessionsController
{
    public function __construct(private readonly MemberSessions $sessions) {}

    /**
     * The member's signed-in devices (TRS-11), the most recently used first.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        return DeviceResource::collection($this->sessions->list($this->user($request)));
    }

    /**
     * Signs one of the member's other devices out. It is signed out at its next request.
     *
     * @throws ApiException not_found, current_device (409: sign this device out with POST /auth/logout)
     */
    public function destroy(Request $request, string $id): Response
    {
        $this->sessions->end($this->user($request), $id, $request);

        return response()->noContent();
    }

    /**
     * Signs out every device except this one ("sign out everywhere else", 12 §1.3).
     */
    public function endOthers(Request $request): JsonResponse
    {
        $ended = $this->sessions->endOthers($this->user($request), $request);

        return response()->json([
            'data' => [
                // How many devices were signed out.
                'ended' => $ended,
            ],
        ]);
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
