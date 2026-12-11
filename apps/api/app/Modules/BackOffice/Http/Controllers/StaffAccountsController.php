<?php

declare(strict_types=1);

namespace App\Modules\BackOffice\Http\Controllers;

use App\Modules\BackOffice\Http\CurrentStaff;
use App\Modules\BackOffice\Http\LocalTimes;
use App\Modules\Identity\Contracts\StaffAccounts;
use App\Modules\Identity\Contracts\StaffMember;
use App\Modules\Identity\Contracts\StaffPermission;
use App\Modules\Identity\Contracts\StaffRole;
use App\Modules\Identity\Contracts\StaffStatus;
use App\Modules\Identity\Contracts\SuspendOutcome;
use App\Shared\Table\TableQuery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Staff accounts (administrators, `staff.manage`): the list, and suspending an account.
 * Creating accounts and changing roles (with a second person, 12) come with the super
 * administrator's screens; until then `php artisan staff:create` makes accounts.
 */
final class StaffAccountsController
{
    public function __construct(
        private readonly StaffAccounts $accounts,
        private readonly LocalTimes $times,
    ) {}

    public function index(Request $request): Response
    {
        $query = TableQuery::fromRequest($request, sortable: ['name', 'email', 'last_sign_in_at'], filterable: ['role', 'status'], defaultSort: 'name');
        /** @var StaffMember $me */
        $me = CurrentStaff::of($request);

        $result = $this->accounts->table($query)->map(fn (StaffMember $staff): array => [
            'id' => $staff->id,
            'name' => $staff->name,
            'email' => $staff->email,
            'roles' => array_map(static fn (StaffRole $role): string => $role->value, $staff->roles),
            'status' => $staff->status->value,
            'totp' => $staff->totpEnrolled,
            'last_sign_in_at' => $staff->lastSignInAt === null ? null : $this->times->dateTime($staff->lastSignInAt),
            // The same rule the server applies (StaffAccounts::suspend); the button only mirrors it.
            'can_suspend' => $staff->id !== $me->id && $staff->status === StaffStatus::Active
                && array_diff(self::keys($staff->permissions), self::keys($me->permissions)) === [],
            'suspend_url' => route('backoffice.accounts.suspend', $staff->id, false),
        ]);

        return Inertia::render('accounts/Index', [
            'accounts' => $result->toArray(),
            'query' => $query->toArray(),
            'roles' => array_map(static fn (StaffRole $role): string => $role->value, StaffRole::cases()),
            'statuses' => array_map(static fn (StaffStatus $status): string => $status->value, StaffStatus::cases()),
        ]);
    }

    public function suspend(Request $request, int $id): RedirectResponse
    {
        // A reason is required for sensitive staff actions, and goes into the audit log (12).
        $data = $request->validate(['reason' => ['required', 'string', 'min:10', 'max:500']]);
        /** @var StaffMember $me */
        $me = CurrentStaff::of($request);

        $outcome = $this->accounts->suspend($id, $me->id, trim($data['reason']));

        return redirect()->back()->with('status', [
            'tone' => $outcome === SuspendOutcome::Suspended ? 'success' : 'error',
            'message' => __('backoffice::ui.accounts.suspend_outcome.'.$outcome->value),
        ]);
    }

    /**
     * @param  list<StaffPermission>  $permissions
     * @return list<string>
     */
    private static function keys(array $permissions): array
    {
        return array_map(static fn (StaffPermission $p): string => $p->value, $permissions);
    }
}
