<?php

declare(strict_types=1);

namespace App\Shared\Audit;

use Illuminate\Support\Facades\Auth;

final readonly class Actor
{
    /** The guard staff sign in with (config/auth.php). Staff and members are different id spaces. */
    public const string STAFF_GUARD = 'staff';

    public function __construct(
        public ActorType $type,
        public ?int $id = null,
    ) {}

    public static function staff(int $id): self
    {
        return new self(ActorType::Staff, $id);
    }

    public static function user(int $id): self
    {
        return new self(ActorType::User, $id);
    }

    public static function guest(): self
    {
        return new self(ActorType::Guest);
    }

    public static function system(): self
    {
        return new self(ActorType::System);
    }

    /**
     * Whoever is signed in on the guard the current request uses: staff in the back office, a
     * member on the API. Outside a web request (a job, a command), the system.
     */
    public static function current(): self
    {
        if (app()->runningInConsole() && ! app()->runningUnitTests()) {
            return self::system();
        }

        $guard = Auth::getDefaultDriver();
        $id = Auth::guard($guard)->id();

        if (! is_int($id) && ! (is_string($id) && ctype_digit($id))) {
            return self::guest();
        }

        return $guard === self::STAFF_GUARD ? self::staff((int) $id) : self::user((int) $id);
    }
}
