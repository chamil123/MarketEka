<?php

declare(strict_types=1);

namespace App\Modules\Business\Actions;

use App\Modules\Business\Contracts\BusinessType;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessMember;
use App\Modules\Catalogue\Contracts\Markets;
use App\Modules\Identity\Contracts\VerificationData;
use App\Modules\Identity\Contracts\VerificationDocument;
use App\Modules\Identity\Contracts\Verifications;
use App\Shared\Http\ApiException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * A member applies as a business (K-5-01, BIZ-01): the business is recorded (or its details
 * changed, while it is not verified) and its papers go to staff through Identity's Verifications.
 * The member owns the business; one business per member [A], so a member of another business's
 * team (K-5-02) leaves it before applying.
 */
final readonly class ApplyAsBusiness
{
    public function __construct(
        private Verifications $verifications,
        private Markets $markets,
    ) {}

    /**
     * @param  list<string>  $photos  the papers' photos, as bytes
     *
     * @throws ApiException business_verified (409), verification_pending (409), in_a_team (409)
     */
    public function apply(int $memberId, string $name, BusinessType $type, string $registrationNo, ?int $cityId, VerificationDocument $document, array $photos): VerificationData
    {
        return DB::transaction(function () use ($memberId, $name, $type, $registrationNo, $cityId, $document, $photos): VerificationData {
            // One business per member at a time (K-5-02): a member of a team leaves it first.
            if (BusinessMember::query()->where('user_id', $memberId)->where('role', '!=', BusinessMember::OWNER)->exists()) {
                throw new ApiException('in_a_team', 'business::errors.in_a_team', 409);
            }
            $business = Business::query()->where('owner_user_id', $memberId)->lockForUpdate()->first();
            if ($business?->verification_status === 'verified') {
                throw new ApiException('business_verified', 'business::errors.business_verified', 409);
            }
            $details = [
                'name' => $name,
                'slug' => self::slug($name),
                'type' => $type,
                'registration_no' => $registrationNo,
                'city_id' => $cityId,
                'verification_status' => 'pending',
                'verified_at' => null,
                'status' => 'active',
            ];
            if ($business === null) {
                $business = Business::query()->create(['market_id' => $this->markets->default()->id, 'owner_user_id' => $memberId, ...$details]);
                BusinessMember::query()->create(['business_id' => $business->id, 'user_id' => $memberId, 'role' => BusinessMember::OWNER, 'invited_by' => null, 'created_at' => now()]);
            } else {
                $business->forceFill($details)->save();
            }

            return $this->verifications->submitBusiness($memberId, $business->id, $name, $document, self::numberEnd($registrationNo), $photos);
        });
    }

    /** The shop page's address part (K-5-03): the name in Latin letters, or "business". */
    private static function slug(string $name): string
    {
        $slug = rtrim(Str::limit(Str::slug($name), 80, ''), '-');

        return strlen($slug) >= 3 ? $slug : 'business';
    }

    /** The last four letters or digits of the number, kept once the papers are deleted (11 §3). */
    private static function numberEnd(string $registrationNo): ?string
    {
        $plain = strtoupper((string) preg_replace('/[^0-9A-Za-z]/', '', $registrationNo));

        return $plain === '' ? null : substr($plain, -4);
    }
}
