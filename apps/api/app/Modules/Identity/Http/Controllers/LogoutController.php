<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Controllers;

use App\Modules\Identity\Actions\MemberSessions;
use App\Modules\Identity\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Laravel\Sanctum\PersonalAccessToken;

final class LogoutController
{
    /**
     * Sign out: ends the cookie session (website) or revokes the token in use (apps).
     */
    public function __invoke(Request $request, MemberSessions $sessions): Response
    {
        /** @var User $user */
        $user = $request->user();
        // The device leaves the member's list of signed-in devices (K-1-14).
        $sessions->endCurrent($request);
        $token = $user->currentAccessToken();

        if ($token instanceof PersonalAccessToken) {
            $token->delete();
        } else {
            Auth::guard('web')->logout();

            if ($request->hasSession()) {
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }
        }

        return response()->noContent();
    }
}
