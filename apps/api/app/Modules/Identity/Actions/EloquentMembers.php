<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Contracts\MemberData;
use App\Modules\Identity\Contracts\Members;
use App\Modules\Identity\Contracts\MemberStatus;
use App\Modules\Identity\Contracts\PhoneNumber;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Models\UserPhone;

final class EloquentMembers implements Members
{
    public function find(int $id): ?MemberData
    {
        $user = User::query()->find($id);
        if ($user === null) {
            return null;
        }

        $phones = [];
        foreach (self::verifiedPhones($user->id) as $phone) {
            $phones[$phone->id] = $phone->e164;
        }

        return new MemberData(
            $user->id,
            $user->public_id,
            $user->kind,
            $user->status,
            $phones,
            displayName: $user->display_name,
            memberSince: $user->created_at,
            postingBlockedUntil: $user->posting_blocked_until,
            locale: $user->locale,
            verifiedEmail: $user->email !== null && $user->email_verified_at !== null ? $user->email : null,
        );
    }

    public function activePublicIds(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        /** @var array<int, string> */
        return User::query()->whereIn('id', $ids)->where('status', MemberStatus::Active->value)
            ->pluck('public_id', 'id')->map(strval(...))->all();
    }

    public function findByPublicId(string $publicId): ?MemberData
    {
        $id = User::query()->where('public_id', $publicId)->value('id');

        return $id === null ? null : $this->find((int) $id);
    }

    public function withVerifiedPhone(PhoneNumber $phone): ?MemberData
    {
        $id = UserPhone::query()->where('e164', $phone->e164)->whereNull('released_at')->whereNotNull('verified_at')->value('user_id');
        $member = $id === null ? null : $this->find((int) $id);

        return $member !== null && $member->isActive() ? $member : null;
    }

    /**
     * A member's verified, active numbers, the primary first.
     *
     * @return list<UserPhone>
     */
    public static function verifiedPhones(int $userId): array
    {
        return UserPhone::query()->where('user_id', $userId)->whereNull('released_at')->whereNotNull('verified_at')
            ->orderByDesc('is_primary')->orderBy('id')->get()->all();
    }
}
