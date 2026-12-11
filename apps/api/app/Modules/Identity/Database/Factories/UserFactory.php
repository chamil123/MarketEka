<?php

declare(strict_types=1);

namespace App\Modules\Identity\Database\Factories;

use App\Modules\Identity\Contracts\MemberKind;
use App\Modules\Identity\Contracts\MemberStatus;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Models\UserIdentity;
use App\Modules\Identity\Models\UserPhone;
use App\Shared\I18n\Locale;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected $model = User::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'display_name' => fake()->firstName(),
            'locale' => Locale::English,
            'kind' => MemberKind::Private,
            'status' => MemberStatus::Active,
        ];
    }

    /** A member who signs in with this verified mobile number (E.164). */
    public function withPhone(string $e164 = '+94771234567'): static
    {
        return $this->afterCreating(function (User $user) use ($e164): void {
            $phone = UserPhone::query()->create([
                'user_id' => $user->id, 'e164' => $e164, 'verified_at' => now(), 'verified_via' => 'sms', 'is_primary' => true,
            ]);
            UserIdentity::query()->create(['user_id' => $user->id, 'provider' => 'phone', 'provider_uid' => $e164, 'created_at' => now()]);
            $user->forceFill(['primary_phone_id' => $phone->id])->save();
        });
    }

    public function suspended(): static
    {
        return $this->state(fn (): array => ['status' => MemberStatus::Suspended]);
    }
}
