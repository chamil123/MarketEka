<?php

declare(strict_types=1);

namespace App\Modules\Identity\Contracts;

use App\Shared\I18n\Locale;
use App\Shared\Table\TableQuery;
use App\Shared\Table\TableResult;

/**
 * Staff accounts: looking them up for the back office, and creating them.
 */
interface StaffAccounts
{
    public function find(int $id): ?StaffMember;

    /**
     * Names of staff accounts, for showing who did what (the audit log).
     *
     * @param  list<int>  $ids
     * @return array<int, string> id => name
     */
    public function names(array $ids): array;

    /**
     * Staff accounts for the back-office list. Searches name and email; filters: `role`, `status`;
     * sorts: `name`, `email`, `last_sign_in_at`.
     *
     * @return TableResult<StaffMember>
     */
    public function table(TableQuery $query): TableResult;

    /**
     * Creates an active account. TOTP is set up at the first sign-in.
     *
     * @param  list<StaffRole>  $roles
     * @param  int|null  $byStaffId  who creates it; null = the system (the command line)
     *
     * @throws \DomainException when the email is taken or a role is at its limit (two super administrators)
     */
    public function create(string $name, string $email, string $password, array $roles, Locale $locale = Locale::English, ?int $byStaffId = null): StaffMember;

    /** The language the back office is shown in for this staff member. */
    public function setLocale(int $id, Locale $locale): void;

    /**
     * Suspends an account (someone leaves, or a login may be stolen): it can no longer sign in,
     * and a session it has ends at its next request. Audited with the reason (12). Nobody may
     * suspend themselves, or an account that has a permission they do not have.
     */
    public function suspend(int $id, int $byStaffId, string $reason): SuspendOutcome;
}
