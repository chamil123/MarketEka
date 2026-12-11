<?php

declare(strict_types=1);

namespace App\Modules\Business\Actions;

use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessBranch;
use App\Modules\Business\Models\BusinessMember;
use App\Modules\Catalogue\Contracts\Places;
use App\Shared\I18n\Locale;
use App\Shared\Privacy\PersonalData;

/**
 * Businesses' part of a member's data (K-4-18, K-5-01, K-5-03; 11 §9): the business they own,
 * with its shop page, and the businesses they act for. Closing the account closes the business they own; erasing deletes it
 * with its members. The papers and the decision are Identity's part.
 */
final readonly class BusinessPersonalData implements PersonalData
{
    public function __construct(
        private Places $places,
        private ShopLogos $logos,
    ) {}

    public function name(): string
    {
        return 'business';
    }

    public function export(int $memberId): array
    {
        $roles = BusinessMember::query()->where('user_id', $memberId)->pluck('role', 'business_id');
        if ($roles->isEmpty()) {
            return [];
        }

        return [
            'businesses' => Business::query()->whereIn('id', $roles->keys()->all())->orderBy('id')->get()->map(fn (Business $business): array => [
                'id' => $business->public_id,
                'name' => $business->name,
                'type' => $business->type->value,
                'registration_no' => $business->registration_no,
                'city' => $business->city_id === null ? null : $this->places->find($business->city_id)?->name(Locale::English),
                'role' => (string) $roles->get($business->id),
                'verification' => $business->verification_status,
                'verified_at' => $business->verified_at?->toIso8601ZuluString(),
                'status' => $business->status,
                'created_at' => $business->created_at->toIso8601ZuluString(),
                // The shop page (K-5-03).
                'about' => $business->about,
                'hours' => $business->hours,
                'branches' => $business->branches->map(fn (BusinessBranch $branch): array => [
                    'name' => $branch->name,
                    'city' => $this->places->find($branch->city_id)?->name(Locale::English),
                    'address' => $branch->address,
                ])->values()->all(),
            ])->all(),
        ];
    }

    public function close(int $memberId): void
    {
        Business::query()->where('owner_user_id', $memberId)->update(['status' => 'closed', 'updated_at' => now()]);
    }

    public function erase(int $memberId): int
    {
        // Its owner's business goes with its members and branches (cascade), and its logo's files;
        // a membership elsewhere goes too.
        foreach (Business::query()->where('owner_user_id', $memberId)->whereNotNull('logo_key')->pluck('logo_key') as $key) {
            $this->logos->delete((string) $key);
        }

        return Business::query()->where('owner_user_id', $memberId)->delete()
            + BusinessMember::query()->where('user_id', $memberId)->delete();
    }
}
