<?php

declare(strict_types=1);

namespace App\Modules\BackOffice\Http\Controllers;

use App\Modules\BackOffice\Http\CurrentStaff;
use App\Modules\BackOffice\Http\Middleware\UseStaffLocale;
use App\Modules\Identity\Contracts\StaffAccounts;
use App\Shared\I18n\Locale;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Switches the back office's language: saved on the account when signed in, else in the session.
 */
final class LocaleController
{
    public function __invoke(Request $request, StaffAccounts $accounts): RedirectResponse
    {
        $data = $request->validate(['locale' => ['required', 'string', Rule::in(Locale::codes())]]);
        $locale = Locale::from($data['locale']);

        $staff = CurrentStaff::of($request);
        if ($staff !== null) {
            $accounts->setLocale($staff->id, $locale);
        }
        $request->session()->put(UseStaffLocale::SESSION_KEY, $locale->value);

        return redirect()->back();
    }
}
