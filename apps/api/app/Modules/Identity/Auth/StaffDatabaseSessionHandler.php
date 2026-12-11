<?php

declare(strict_types=1);

namespace App\Modules\Identity\Auth;

use Illuminate\Session\DatabaseSessionHandler;
use Illuminate\Support\Facades\Auth;

/**
 * Stores staff sessions in `staff_sessions`, with the staff member's id (not a member's).
 */
final class StaffDatabaseSessionHandler extends DatabaseSessionHandler
{
    /**
     * @param  array<string, mixed>  $payload
     */
    protected function addUserInformation(&$payload): static
    {
        $id = Auth::guard('staff')->id();
        $payload['staff_user_id'] = is_int($id) || is_string($id) ? $id : null;

        return $this;
    }
}
