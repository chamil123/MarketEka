<?php

declare(strict_types=1);

namespace App\Modules\BackOffice\Http\Controllers;

use App\Modules\BackOffice\Http\PendingSignIn;
use App\Modules\Identity\Contracts\StaffAccounts;
use App\Modules\Identity\Contracts\StaffMember;
use App\Modules\Identity\Contracts\StaffSignIn;
use App\Modules\Identity\Contracts\StaffStatus;
use App\Shared\Limits\Limits;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Step 2 of the staff sign-in: the code from the authenticator app, or, the first time, setting
 * the app up (TOTP is mandatory for staff, 12). Nobody reaches the back office without it.
 */
final class TotpController
{
    public function __construct(
        private readonly StaffSignIn $signIn,
        private readonly StaffAccounts $accounts,
        private readonly Limits $limits,
    ) {}

    public function show(Request $request): Response|RedirectResponse
    {
        $member = $this->pending($request);
        if ($member === null) {
            return redirect()->route('backoffice.sign-in');
        }
        if (! $member->totpEnrolled) {
            return redirect()->route('backoffice.sign-in.set-up');
        }

        return Inertia::render('auth/Code', [
            'submit' => route('backoffice.sign-in.code.store', absolute: false),
            'restart' => route('backoffice.sign-in', absolute: false),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $member = $this->pending($request);
        if ($member === null || ! $member->totpEnrolled) {
            return redirect()->route('backoffice.sign-in');
        }

        $code = $this->code($request, $member->id);
        if (! $this->signIn->verifyTotp($member->id, $code)) {
            $this->failed($request, $member->id);
        }

        return $this->complete($request, $member->id);
    }

    public function setUp(Request $request): Response|RedirectResponse
    {
        $member = $this->pending($request);
        if ($member === null) {
            return redirect()->route('backoffice.sign-in');
        }
        if ($member->totpEnrolled) {
            return redirect()->route('backoffice.sign-in.code');
        }

        $enrolment = $this->signIn->totpEnrolment($member->id);

        return Inertia::render('auth/SetUp', [
            'submit' => route('backoffice.sign-in.set-up.store', absolute: false),
            'restart' => route('backoffice.sign-in', absolute: false),
            // The QR code as an image source, so the page never inserts markup.
            'qr' => 'data:image/svg+xml;base64,'.base64_encode($enrolment->qrSvg),
            // The secret in groups of four, for typing into the app by hand.
            'secret' => trim(chunk_split($enrolment->secret, 4, ' ')),
        ]);
    }

    public function confirm(Request $request): RedirectResponse
    {
        $member = $this->pending($request);
        if ($member === null || $member->totpEnrolled) {
            return redirect()->route('backoffice.sign-in');
        }

        $code = $this->code($request, $member->id);
        if (! $this->signIn->confirmTotp($member->id, $code)) {
            $this->failed($request, $member->id);
        }

        return $this->complete($request, $member->id);
    }

    /** The account waiting for its code, if the wait has not expired and it may still sign in. */
    private function pending(Request $request): ?StaffMember
    {
        $id = PendingSignIn::staffId($request);
        $member = $id === null ? null : $this->accounts->find($id);

        return $member?->status === StaffStatus::Active ? $member : null;
    }

    private function code(Request $request, int $staffId): string
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:12']]);
        // Counted before the code is compared: parallel guesses each take a try.
        SignInController::guard(fn () => $this->limits->take('staff_code', $request, (string) $staffId), 'code');

        return $data['code'];
    }

    /**
     * @throws ValidationException
     */
    private function failed(Request $request, int $staffId): never
    {
        // Already counted in code().
        throw ValidationException::withMessages(['code' => __('backoffice::ui.sign_in.code_failed')]);
    }

    private function complete(Request $request, int $staffId): RedirectResponse
    {
        $this->limits->clear('staff_code', $request, (string) $staffId);
        PendingSignIn::forget($request);

        Auth::guard('staff')->loginUsingId($staffId); // also gives the session a new id
        $this->signIn->recordSignIn($staffId, (string) $request->ip());

        return redirect()->route('backoffice.home');
    }
}
