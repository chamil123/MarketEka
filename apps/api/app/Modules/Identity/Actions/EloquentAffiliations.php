<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Contracts\Affiliations;
use App\Modules\Identity\Contracts\MemberKind;
use App\Modules\Identity\Contracts\VerificationStatus;
use App\Modules\Identity\Events\MemberAffiliationChanged;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Models\UserVerification;
use Illuminate\Support\Facades\DB;

/**
 * `users.business_id` (K-5-02). A member who works for a business sells as a trader (07 §2.5); one
 * who leaves sells as a private person again, unless staff once verified a business of their own
 * (an owner whose badge was withdrawn stays a trader, as K-5-01 left them).
 */
final class EloquentAffiliations implements Affiliations
{
    public function businessOf(int $memberId): ?int
    {
        $id = User::query()->whereKey($memberId)->value('business_id');

        return $id === null ? null : (int) $id;
    }

    public function join(int $memberId, int $businessId): void
    {
        DB::transaction(static function () use ($memberId, $businessId): void {
            $user = User::query()->whereKey($memberId)->lockForUpdate()->first();
            if ($user === null || $user->business_id === $businessId) {
                return;
            }
            $previous = $user->business_id;
            $user->forceFill(['business_id' => $businessId, 'kind' => MemberKind::Trader])->save();
            event(new MemberAffiliationChanged($memberId, $businessId, $previous));
        });
    }

    public function leave(int $memberId): void
    {
        DB::transaction(static function () use ($memberId): void {
            $user = User::query()->whereKey($memberId)->lockForUpdate()->first();
            if ($user === null || $user->business_id === null) {
                return;
            }
            $previous = $user->business_id;
            $ownBusiness = UserVerification::query()->where('user_id', $memberId)->where('type', UserVerification::BUSINESS)
                ->whereIn('status', [VerificationStatus::Approved->value, VerificationStatus::Revoked->value])->exists();
            $user->forceFill(['business_id' => null, 'kind' => $ownBusiness ? MemberKind::Trader : MemberKind::Private])->save();
            event(new MemberAffiliationChanged($memberId, null, $previous));
        });
    }

    public function teamOf(int $ownerId): array
    {
        $businesses = UserVerification::query()->where('user_id', $ownerId)->where('type', UserVerification::BUSINESS)
            ->whereNotNull('business_id')->distinct()->pluck('business_id')->all();
        if ($businesses === []) {
            return [];
        }

        /** @var list<int> */
        return User::query()->whereIn('business_id', $businesses)->whereKeyNot($ownerId)->orderBy('id')
            ->pluck('id')->map(static fn (mixed $id): int => (int) $id)->values()->all();
    }

    public function ownerOf(int $memberId): ?int
    {
        $business = $this->businessOf($memberId);
        $owner = $business === null ? null : UserVerification::query()->where('business_id', $business)->where('type', UserVerification::BUSINESS)
            ->orderByDesc('id')->value('user_id');

        return $owner === null ? null : (int) $owner;
    }
}
