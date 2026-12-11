<?php

declare(strict_types=1);

namespace App\Modules\BackOffice\Http\Controllers;

use App\Shared\Audit\Actor;
use App\Shared\Audit\AuditLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;

final class SignOutController
{
    public function __invoke(Request $request, AuditLog $audit): RedirectResponse
    {
        $guard = Auth::guard('staff');
        $id = $guard->id();

        if (is_int($id) || is_string($id)) {
            $audit->record('staff.signed_out', 'staff_user', (int) $id, actor: Actor::staff((int) $id));
        }

        $guard->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        // Encrypted page history becomes unreadable: the back button shows nothing after sign-out.
        Inertia::clearHistory();

        return redirect()->route('backoffice.sign-in');
    }
}
