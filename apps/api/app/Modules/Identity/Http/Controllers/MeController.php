<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Controllers;

use App\Modules\Identity\Http\Resources\UserResource;
use App\Modules\Identity\Models\User;
use Illuminate\Http\Request;

final class MeController
{
    /**
     * The signed-in user.
     */
    public function __invoke(Request $request): UserResource
    {
        /** @var User $user */
        $user = $request->user();

        // Fresh from the database, with the phone (and never a 201 for a just-created member).
        return new UserResource($user->fresh(['primaryPhone']) ?? $user);
    }
}
