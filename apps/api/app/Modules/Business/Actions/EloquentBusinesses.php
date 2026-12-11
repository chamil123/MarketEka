<?php

declare(strict_types=1);

namespace App\Modules\Business\Actions;

use App\Modules\Business\Contracts\BusinessData;
use App\Modules\Business\Contracts\Businesses;
use App\Modules\Business\Models\Business;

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
