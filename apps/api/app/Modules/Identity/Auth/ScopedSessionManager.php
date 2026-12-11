<?php

declare(strict_types=1);

namespace App\Modules\Identity\Auth;

use Illuminate\Session\SessionManager;
use Illuminate\Session\Store;

/**
 * Laravel's session manager, able to hand out another store for the length of one request.
 *
 * Back-office requests use the staff store (StaffSession): StartStaffSession scopes the manager
 * to it, so everything that asks for "the session" — redirects with errors, flashed messages,
 * Inertia's history and flash data — reads and writes the staff session, not a member's.
 * Bound as `session` by IdentityServiceProvider; outside a staff request it behaves as Laravel's.
 */
final class ScopedSessionManager extends SessionManager
{
    private ?Store $scoped = null;

    public function useStore(?Store $store): void
    {
        $this->scoped = $store;
    }

    /**
     * @param  string|null  $driver
     */
    public function driver($driver = null): mixed
    {
        return $driver === null && $this->scoped !== null ? $this->scoped : parent::driver($driver);
    }
}
