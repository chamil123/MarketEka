<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Contracts\MemberDirectory;
use App\Modules\Identity\Contracts\MemberKind;
use App\Modules\Identity\Contracts\MemberStatus;
use App\Modules\Identity\Contracts\PhoneNumber;
use App\Modules\Identity\Models\MemberSession;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Models\UserPhone;
use App\Shared\Table\TableQuery;
use App\Shared\Table\TableResult;

/**
 * A number people type (077 123 4567, +94 77…) is searched as a number, among every number the
 * member has held: a scammer who released one is still found by it. Anything else is searched in
 * the name, email and public id.
 */
final class EloquentMemberDirectory implements MemberDirectory
{
    public function search(TableQuery $query): TableResult
    {
        $users = User::query()->with('primaryPhone');
        $phone = $query->search === '' ? null : PhoneNumber::parse($query->search);
        if ($phone !== null) {
            $users->whereIn('id', UserPhone::query()->select('user_id')->where('e164', $phone->e164));
        } else {
            $query->applySearch($users, ['display_name', 'email', 'public_id']);
        }
        if (($status = MemberStatus::tryFrom((string) $query->filter('status'))) !== null) {
            $users->where('status', $status->value);
        }
        if (($kind = MemberKind::tryFrom((string) $query->filter('kind'))) !== null) {
            $users->where('kind', $kind->value);
        }
        $query->applySort($users, ['created_at' => 'created_at', 'last_seen_at' => 'last_seen_at']);

        return $query->paginate($users, static fn (User $user): array => [
            'id' => $user->id,
            'public_id' => $user->public_id,
            'name' => $user->display_name,
            'phone' => $user->phoneNumber()?->national(),
            'kind' => $user->kind->value,
            'status' => $user->status->value,
            'created_at' => $user->created_at?->toIso8601ZuluString(),
            'last_seen_at' => $user->last_seen_at?->toIso8601ZuluString(),
        ]);
    }

    public function profile(string $publicId): ?array
    {
        $user = User::query()->where('public_id', $publicId)->first();
        if ($user === null) {
            return null;
        }

        $phones = UserPhone::query()->where('user_id', $user->id)->orderByDesc('is_primary')->orderBy('id')->get()
            ->map(static fn (UserPhone $phone): array => [
                'number' => PhoneNumber::parse($phone->e164)?->national() ?? $phone->e164,
                'verified' => $phone->verified_at !== null,
                'primary' => (bool) $phone->is_primary,
                'released' => $phone->released_at !== null,
            ])->values()->all();

        return [
            'id' => $user->id,
            'public_id' => $user->public_id,
            'name' => $user->display_name,
            'email' => $user->email,
            'kind' => $user->kind->value,
            'status' => $user->status->value,
            'locale' => $user->locale->value,
            'created_at' => $user->created_at?->toIso8601ZuluString(),
            'last_seen_at' => $user->last_seen_at?->toIso8601ZuluString(),
            'posting_blocked_until' => $user->posting_blocked_until?->toIso8601ZuluString(),
            'sessions' => MemberSession::query()->where('user_id', $user->id)->active()->count(),
            'phones' => $phones,
        ];
    }
}
