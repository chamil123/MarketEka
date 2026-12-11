<?php

declare(strict_types=1);

namespace App\Modules\Identity\Contracts;

use App\Shared\I18n\Locale;
use Carbon\CarbonImmutable;

/**
 * A staff account as other modules see it. Never carries the password or the TOTP secret.
 */
final readonly class StaffMember
{
    /**
     * @param  list<StaffRole>  $roles
     * @param  list<StaffPermission>  $permissions  the union of the roles' grants
     */
    public function __construct(
        public int $id,
        public string $name,
        public string $email,
        public StaffStatus $status,
        public Locale $locale,
        public array $roles,
        public array $permissions,
        public bool $totpEnrolled,
        public ?CarbonImmutable $lastSignInAt,
    ) {}

    public function can(StaffPermission $permission): bool
    {
        return in_array($permission, $this->permissions, true);
    }
}
