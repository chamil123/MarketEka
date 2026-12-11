<?php

declare(strict_types=1);

namespace App\Modules\Identity\Database\Factories;

use App\Modules\Identity\Contracts\StaffRole;
use App\Modules\Identity\Contracts\StaffStatus;
use App\Modules\Identity\Models\Role;
use App\Modules\Identity\Models\StaffUser;
use App\Shared\I18n\Locale;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

/**
 * @extends Factory<StaffUser>
 */
class StaffUserFactory extends Factory
{
    protected $model = StaffUser::class;

    /** The password every factory account has. */
    public const string PASSWORD = 'correct horse battery staple';

    /** A fixed Base32 TOTP secret for accounts made withTotp(). */
    public const string TOTP_SECRET = 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP';

    /** @var string|null hashed once per process (Argon2id is slow on purpose); the "hashed" cast keeps a ready hash */
    private static ?string $hash = null;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'password' => self::$hash ??= Hash::make(self::PASSWORD),
            'locale' => Locale::English,
            'status' => StaffStatus::Active,
        ];
    }

    /** TOTP set up and confirmed, with TOTP_SECRET. */
    public function withTotp(string $secret = self::TOTP_SECRET): static
    {
        return $this->state(fn (): array => ['totp_secret' => $secret, 'totp_confirmed_at' => now()]);
    }

    public function suspended(): static
    {
        return $this->state(fn (): array => ['status' => StaffStatus::Suspended]);
    }

    public function role(StaffRole ...$roles): static
    {
        return $this->afterCreating(function (StaffUser $staff) use ($roles): void {
            $ids = Role::query()->whereIn('key', array_map(static fn (StaffRole $r): string => $r->value, $roles))->pluck('id');
            $staff->roles()->attach($ids, ['created_at' => now()]);
        });
    }
}
