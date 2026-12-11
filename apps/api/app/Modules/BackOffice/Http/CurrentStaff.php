<?php

declare(strict_types=1);

namespace App\Modules\BackOffice\Http;

use App\Modules\Identity\Contracts\StaffAccounts;
use App\Modules\Identity\Contracts\StaffMember;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * The signed-in staff member, looked up once per request through the Identity contract.
 */
final class CurrentStaff
{
    private const string ATTRIBUTE = 'backoffice.staff';

    public static function of(Request $request): ?StaffMember
    {
        if ($request->attributes->has(self::ATTRIBUTE)) {
            $cached = $request->attributes->get(self::ATTRIBUTE);

            return $cached instanceof StaffMember ? $cached : null;
        }

        $id = Auth::guard('staff')->id();
        $member = is_int($id) || (is_string($id) && ctype_digit($id)) ? app(StaffAccounts::class)->find((int) $id) : null;
        $request->attributes->set(self::ATTRIBUTE, $member);

        return $member;
    }

    public static function forget(Request $request): void
    {
        $request->attributes->remove(self::ATTRIBUTE);
    }
}
