<?php

declare(strict_types=1);

namespace App\Modules\Identity\Auth;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\EncryptedStore;
use Illuminate\Session\Store;
use SessionHandlerInterface;

/**
 * The staff session store: its own cookie (config/staff.php) and, with the database driver, its
 * own table (`staff_sessions`), so staff and member sessions never mix (10 §11, 12).
 *
 * The store keeps sessions a little longer than the idle limit; KeepStaffSessionValid signs the
 * person out at the limit itself, records it, and says why on the sign-in page.
 */
final class StaffSession
{
    /** Container id of the store. */
    public const string STORE = 'identity.staff_session';

    /** Minutes the store keeps an untouched session, beyond the idle limit. */
    private const int GRACE_MINUTES = 5;

    public static function make(Application $app): Store
    {
        $config = $app['config'];
        $minutes = (int) $config->get('staff.session.idle_minutes', 30) + self::GRACE_MINUTES;
        $name = (string) $config->get('staff.session.cookie', 'marketeka_staff');
        $serialization = (string) $config->get('session.serialization', 'php');

        $handler = self::handler($app, (string) $config->get('session.driver'), $minutes);

        return $config->get('session.encrypt')
            ? new EncryptedStore($name, $handler, $app['encrypter'], null, $serialization)
            : new Store($name, $handler, null, $serialization);
    }

    /** Whether the handler holds staff sessions only, so collecting its garbage cannot touch members' sessions. */
    public static function hasOwnHandler(Store $store): bool
    {
        return $store->getHandler() instanceof StaffDatabaseSessionHandler || $store->getHandler() instanceof ArraySessionHandler;
    }

    private static function handler(Application $app, string $driver, int $minutes): SessionHandlerInterface
    {
        return match ($driver) {
            'database' => new StaffDatabaseSessionHandler(
                $app['db']->connection($app['config']->get('session.connection')),
                'staff_sessions',
                $minutes,
                $app,
            ),
            'array' => new ArraySessionHandler($minutes),
            // Other drivers keep sessions by random id, so sharing the members' handler is safe.
            default => $app['session']->driver()->getHandler(),
        };
    }
}
