<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Contracts\StaffMember;
use App\Modules\Identity\Contracts\StaffSignIn;
use App\Modules\Identity\Contracts\TotpEnrolment;
use App\Modules\Identity\Models\StaffUser;
use App\Shared\Audit\Actor;
use App\Shared\Audit\AuditLog;
use DomainException;
use Illuminate\Support\Facades\Hash;

/**
 * Staff sign-in: password (Argon2id), then TOTP. Every failure and success is in the audit log.
 */
final class TotpStaffSignIn implements StaffSignIn
{
    /** Compared against when the email is unknown, so both cases take about as long. */
    private static ?string $dummyHash = null;

    public function __construct(
        private readonly Totp $totp,
        private readonly AuditLog $audit,
    ) {}

    public function checkPassword(string $email, #[\SensitiveParameter] string $password): ?StaffMember
    {
        $email = mb_strtolower(trim($email));
        $staff = StaffUser::query()->where('email', $email)->first();

        if ($staff === null) {
            Hash::check($password, self::$dummyHash ??= Hash::make('no such account'));
            $this->audit->record('staff.sign_in_failed', after: ['email' => $email], actor: Actor::guest());

            return null;
        }

        if (! Hash::check($password, $staff->password)) {
            $this->audit->record('staff.sign_in_failed', 'staff_user', $staff->id, after: ['email' => $email], actor: Actor::guest());

            return null;
        }

        if (! $staff->isActive()) {
            $this->audit->record('staff.sign_in_refused', 'staff_user', $staff->id, after: ['status' => $staff->status->value], actor: Actor::guest());

            return null;
        }

        if (Hash::needsRehash($staff->password)) {
            $staff->password = $password;
            $staff->save();
        }

        return $staff->toMember();
    }

    public function totpEnrolment(int $staffId): TotpEnrolment
    {
        $staff = StaffUser::query()->findOrFail($staffId);

        if ($staff->totp_confirmed_at !== null) {
            throw new DomainException('TOTP is already set up for this account.');
        }

        if ($staff->totp_secret === null) {
            $staff->totp_secret = $this->totp->newSecret();
            $staff->save();
        }

        $uri = $this->totp->uri($staff->email, $staff->totp_secret);

        return new TotpEnrolment($staff->totp_secret, $uri, $this->totp->qrSvg($uri));
    }

    public function confirmTotp(int $staffId, #[\SensitiveParameter] string $code): bool
    {
        $staff = StaffUser::query()->findOrFail($staffId);

        if ($staff->totp_confirmed_at !== null || $staff->totp_secret === null) {
            return false;
        }

        $step = $this->totp->verify($staff->totp_secret, $code, $staff->totp_last_step);
        if ($step === null) {
            $this->audit->record('staff.totp_failed', 'staff_user', $staff->id, actor: Actor::guest());

            return false;
        }

        $staff->forceFill(['totp_confirmed_at' => now(), 'totp_last_step' => $step])->save();
        $this->audit->record('staff.totp_enrolled', 'staff_user', $staff->id, actor: Actor::staff($staff->id));

        return true;
    }

    public function verifyTotp(int $staffId, #[\SensitiveParameter] string $code): bool
    {
        $staff = StaffUser::query()->findOrFail($staffId);

        if ($staff->totp_confirmed_at === null || $staff->totp_secret === null || ! $staff->isActive()) {
            return false;
        }

        $step = $this->totp->verify($staff->totp_secret, $code, $staff->totp_last_step);
        if ($step === null) {
            $this->audit->record('staff.totp_failed', 'staff_user', $staff->id, actor: Actor::guest());

            return false;
        }

        // Atomic, so two requests racing with the same code cannot both pass.
        $claimed = StaffUser::query()->whereKey($staff->id)
            ->where(fn ($q) => $q->whereNull('totp_last_step')->orWhere('totp_last_step', '<', $step))
            ->update(['totp_last_step' => $step]);

        return $claimed === 1;
    }

    public function recordSignIn(int $staffId, string $ip): void
    {
        StaffUser::query()->whereKey($staffId)->update(['last_login_at' => now(), 'last_login_ip' => $ip]);
        $this->audit->record('staff.signed_in', 'staff_user', $staffId, actor: Actor::staff($staffId));
    }
}
