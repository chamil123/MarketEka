<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Resources;

use App\Modules\Catalogue\Contracts\Places;
use App\Modules\Identity\Models\User;
use App\Shared\I18n\Locale;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The signed-in member's own account (GET /api/v1/me, and after sign-in).
 *
 * @mixin User
 */
final class UserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var User $user */
        $user = $this->resource;
        $phone = $user->phoneNumber();
        $districtId = $user->profile?->district_id;
        $district = $districtId === null ? null : app(Places::class)->find($districtId);

        // Cast every value: the OpenAPI types then come from the code, not from the database schema.
        return [
            // The member's public id; the API never exposes sequential ids (12).
            'id' => (string) $user->public_id,
            // Chosen by the member; null until they set one (K-1-13).
            'display_name' => $user->display_name === null ? null : (string) $user->display_name,
            // The verified mobile number they sign in with, as people write it: 077 123 4567.
            'phone' => $phone?->national(),
            'email' => $user->email === null ? null : (string) $user->email,
            // The language Marketeka writes to them in.
            'locale' => $user->locale,
            // private or trader, shown on their ads.
            'kind' => $user->kind,
            'member_since' => $user->created_at?->toIso8601ZuluString(),
            // The district they are in (K-1-13), with its name in the request's language.
            'district' => $district === null ? null : [
                'slug' => (string) $district->slug,
                'name' => (string) $district->name(Locale::current()),
            ],
        ];
    }
}
