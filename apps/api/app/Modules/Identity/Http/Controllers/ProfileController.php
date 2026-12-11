<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Controllers;

use App\Modules\Identity\Actions\UpdateProfile;
use App\Modules\Identity\Http\Resources\UserResource;
use App\Modules\Identity\Models\User;
use App\Shared\I18n\Locale;
use App\Shared\Limits\Limits;
use App\Shared\Limits\TooManyAttempts;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class ProfileController
{
    // In the constructor: Scramble would read classes in the method's parameters as request bodies.
    public function __construct(
        private readonly UpdateProfile $update,
        private readonly Limits $limits,
    ) {}

    /**
     * Changes the member's profile (ACC-04): their name, language or district. Send only the
     * fields that change; null removes the name or the district.
     *
     * @throws ValidationException display_name (2 to 40 letters, no phone number, email or link), district
     * @throws TooManyAttempts after many changes in a day (profile_update)
     */
    public function __invoke(Request $request): UserResource
    {
        $data = $request->validate([
            // How other members see them; null removes it.
            'display_name' => ['sometimes', 'nullable', 'string', 'max:200'],
            // The language Marketeka writes to them in.
            'locale' => ['sometimes', Rule::enum(Locale::class)],
            // The slug of their district (GET /api/v1/locations); null removes it.
            'district' => ['sometimes', 'nullable', 'string', 'max:96'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $this->limits->hit('profile_update', $request);
        ($this->update)($user, $data);

        return new UserResource($user->fresh(['primaryPhone', 'profile']) ?? $user);
    }
}
