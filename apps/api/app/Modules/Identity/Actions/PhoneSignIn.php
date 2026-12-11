<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Contracts\MemberKind;
use App\Modules\Identity\Contracts\MemberStatus;
use App\Modules\Identity\Contracts\PhoneNumber;
use App\Modules\Identity\Models\BlockedNumber;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Models\UserIdentity;
use App\Modules\Identity\Models\UserPhone;
use App\Shared\Audit\Actor;
use App\Shared\Audit\AuditLog;
use App\Shared\Http\ApiException;
use App\Shared\I18n\Locale;
use App\Shared\Messaging\Channel;
use Illuminate\Support\Facades\DB;

/**
 * After a right code: the member who owns the number, or a new member with it (ACC-01). There is
 * no separate sign-up: a person's first sign-in creates the account, in the language they used.
 * Suspended, banned and deleted accounts cannot sign in. Both events go into the audit log (12).
 */
final class PhoneSignIn
{
    public function __construct(private readonly AuditLog $audit) {}

    /**
     * @return array{user: User, new: bool}
     *
     * @throws ApiException account_closed
     */
    public function __invoke(PhoneNumber $phone, Channel $verifiedBy, Locale $locale): array
    {
        return DB::transaction(function () use ($phone, $verifiedBy, $locale): array {
            $owned = UserPhone::query()->where('active_e164', $phone->e164)->lockForUpdate()->first();
            $new = $owned === null;

            if ($owned !== null) {
                $user = User::query()->withTrashed()->findOrFail($owned->user_id);
            } elseif (BlockedNumber::blocks($phone)) {
                // The number of a banned account whose data was erased (K-4-18).
                throw new ApiException('account_closed', 'identity::errors.account_closed', 403);
            } else {
                $user = User::query()->create(['locale' => $locale, 'kind' => MemberKind::Private, 'status' => MemberStatus::Active]);
                $owned = UserPhone::query()->create([
                    'user_id' => $user->id, 'e164' => $phone->e164, 'verified_at' => now(), 'verified_via' => $verifiedBy->value, 'is_primary' => true,
                ]);
                $user->forceFill(['primary_phone_id' => $owned->id])->save();
                $this->audit->record('identity.member.created', 'user', $user->id, after: ['verified_via' => $verifiedBy->value], actor: Actor::user($user->id));
            }

            if ($user->status !== MemberStatus::Active || $user->trashed()) {
                throw new ApiException('account_closed', 'identity::errors.account_closed', 403);
            }

            UserIdentity::query()->updateOrCreate(
                ['provider' => 'phone', 'provider_uid' => $phone->e164],
                ['user_id' => $user->id, 'last_used_at' => now()],
            );
            $user->forceFill(['last_seen_at' => now()])->save();
            $this->audit->record('identity.member.signed_in', 'user', $user->id, after: ['by' => 'phone', 'channel' => $verifiedBy->value], actor: Actor::user($user->id));

            return ['user' => $user, 'new' => $new];
        });
    }
}
