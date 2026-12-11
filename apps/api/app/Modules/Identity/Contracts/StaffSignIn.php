<?php

declare(strict_types=1);

namespace App\Modules\Identity\Contracts;

/**
 * The two steps of a staff sign-in: password, then a TOTP code (12: both mandatory).
 * The caller (the back office) keeps the state between the steps and starts the session.
 */
interface StaffSignIn
{
    /** Session flash key: why a staff session was ended ('idle' or 'suspended'). */
    public const string SIGNED_OUT = 'staff.signed_out';

    /**
     * The active account with this email and password, or null. The caller learns nothing about
     * which part was wrong, and the check takes about as long when the email does not exist.
     */
    public function checkPassword(string $email, string $password): ?StaffMember;

    /**
     * Starts TOTP set-up for an account that has none confirmed, or returns the one in progress,
     * so that a reload shows the same QR code.
     *
     * @throws \DomainException when the account already has TOTP confirmed
     */
    public function totpEnrolment(int $staffId): TotpEnrolment;

    /** Confirms set-up with a first code from the app. */
    public function confirmTotp(int $staffId, string $code): bool;

    /** Checks a code for an account with TOTP confirmed. Each code works once. */
    public function verifyTotp(int $staffId, string $code): bool;

    public function recordSignIn(int $staffId, string $ip): void;
}
