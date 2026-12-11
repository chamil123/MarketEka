<?php

declare(strict_types=1);

namespace App\Modules\BackOffice\Http\Controllers;

use App\Modules\BackOffice\Http\PendingSignIn;
use App\Modules\Identity\Contracts\StaffSignIn;
use App\Shared\Limits\Limits;
use App\Shared\Limits\TooManyAttempts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Step 1 of the staff sign-in: email and password (12: password plus TOTP, separate login path).
 */
final class SignInController
{
    public function show(Request $request): Response
    {
        $reason = $request->session()->get(StaffSignIn::SIGNED_OUT);

        return Inertia::render('auth/SignIn', [
            'submit' => route('backoffice.sign-in.store', absolute: false),
            // Why the last session ended, if it was not the person's choice: 'idle' or 'suspended'.
            'signedOut' => is_string($reason) ? $reason : null,
        ]);
    }

    public function store(Request $request, StaffSignIn $signIn, Limits $limits): RedirectResponse
    {
        $data = $request->validate([
            'email' => ['required', 'string', 'email', 'max:190'],
            'password' => ['required', 'string', 'max:200'],
        ]);
        $email = mb_strtolower(trim($data['email']));

        // Per account and address, with an hourly ceiling per address (config/limits.php).
        self::guard(fn () => $limits->check('staff_sign_in', $request, $email), 'email');

        $member = $signIn->checkPassword($data['email'], $data['password']);
        if ($member === null) {
            self::guard(fn () => $limits->hit('staff_sign_in', $request, $email), 'email');

            throw ValidationException::withMessages(['email' => __('backoffice::ui.sign_in.failed')]);
        }

        $limits->clear('staff_sign_in', $request, $email);
        $request->session()->regenerate();
        PendingSignIn::start($request, $member->id);

        return redirect()->route($member->totpEnrolled ? 'backoffice.sign-in.code' : 'backoffice.sign-in.set-up');
    }

    /**
     * Runs a limit check, showing a refusal under the form field like any other error.
     *
     * @param  callable(): void  $check
     *
     * @throws ValidationException
     */
    public static function guard(callable $check, string $field): void
    {
        try {
            $check();
        } catch (TooManyAttempts $e) {
            throw ValidationException::withMessages([$field => $e->describe()]);
        }
    }
}
