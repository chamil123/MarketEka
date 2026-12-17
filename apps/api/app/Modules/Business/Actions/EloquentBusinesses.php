<?php

declare(strict_types=1);

namespace App\Modules\Business\Actions;

use App\Modules\Business\Contracts\BusinessData;
use App\Modules\Business\Contracts\Businesses;
use App\Modules\Business\Contracts\TeamMember;
use App\Modules\Business\Contracts\TeamRole;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessInvitation;
use App\Modules\Business\Models\BusinessMember;

final class EloquentBusinesses implements Businesses
{
    public function find(int $id): ?BusinessData
    {
        $business = Business::query()->find($id);

        return $business === null ? null : self::data($business);
    }

    public function ownedBy(int $memberId): ?BusinessData
    {
        $business = Business::query()->where('owner_user_id', $memberId)->first();

        return $business === null ? null : self::data($business);
    }

    public function team(int $businessId): array
    {
        $order = [TeamRole::Owner->value => 0, TeamRole::Manager->value => 1, TeamRole::Agent->value => 2];

        return BusinessMember::query()->where('business_id', $businessId)->orderBy('created_at')->orderBy('id')->get()
            ->sortBy(static fn (BusinessMember $member): int => $order[$member->role] ?? 3)
            ->map(static fn (BusinessMember $member): TeamMember => new TeamMember($member->user_id, $member->teamRole(), $member->created_at))
            ->values()->all();
    }

    public function invitationsWaiting(int $businessId): int
    {
        return BusinessInvitation::open(BusinessInvitation::query())->where('business_id', $businessId)->count();
    }

    public static function data(Business $business): BusinessData
    {
        return new BusinessData(
            id: $business->id,
            publicId: $business->public_id,
            ownerId: $business->owner_user_id,
            name: $business->name,
            type: $business->type,
            registrationNo: $business->registration_no,
            cityId: $business->city_id,
            verification: $business->verification_status,
            verifiedAt: $business->verified_at,
            status: $business->status,
        );
    }
}
