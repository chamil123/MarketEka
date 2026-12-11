<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Contracts\EmailAddress;
use App\Modules\Identity\Contracts\MemberKind;
use App\Modules\Identity\Contracts\MemberStatus;
use App\Modules\Identity\Models\BlockedNumber;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Models\UserIdentity;
use App\Shared\Audit\Actor;
use App\Shared\Audit\AuditLog;
use App\Shared\Http\ApiException;
use App\Shared\I18n\Locale;
use Illuminate\Support\Facades\DB;

/**
 * After a right code to an email address (ACC-03, K-1-12), or Google's word that the address is
 * the person's: the member whose verified address it is, or a new member with it. As with phones,
 * there is no separate sign-up, and suspended, banned and deleted accounts cannot sign in.
 *
 * A member found by email has proved the address; one created here has no phone yet. Posting in
 * categories that need a verified phone asks for one then (FR-A3: an email, plus a contact number
 * verified by its owner).
 */
final class EmailSignIn
{
    public function __construct(private readonly AuditLog $audit) {}

    /**
     * @param  string  $by  how the address was proved: email (a code) or google
     * @param  array{provider: string, uid: string}|null  $identity  the way in, when not a code to the address (Google's account id)
     * @return array{user: User, new: bool}
     *
     * @throws ApiException account_closed
     */
    public function __invoke(EmailAddress $email, Locale $locale, string $by = 'email', ?array $identity = null): array
    {
        return DB::transaction(function () use ($email, $locale, $by, $identity): array {
            $user = User::query()->withTrashed()->where('email', $email->address)->lockForUpdate()->first();
            $new = $user === null;

            if ($user === null) {
                // The address of a banned account whose data was erased (K-4-18).
                if (BlockedNumber::blocks($email)) {
                    throw new ApiException('account_closed', 'identity::errors.account_closed', 403);
                }
                $user = User::query()->create([
                    'email' => $email->address, 'email_verified_at' => now(),
                    'locale' => $locale, 'kind' => MemberKind::Private, 'status' => MemberStatus::Active,
                ]);
                $this->audit->record('identity.member.created', 'user', $user->id, after: ['verified_via' => $by], actor: Actor::user($user->id));
            } elseif ($user->email_verified_at === null) {
                $user->forceFill(['email_verified_at' => now()])->save();
            }

            // The way in that was used: the address (a code to it), or Google's account.
            $used = $identity ?? ['provider' => 'email', 'uid' => $email->address];

            return ['user' => self::signedIn($this->audit, $user, $by, $used), 'new' => $new];
        });
    }

    /**
     * The checks and records every sign-in shares: the account may sign in, how it did is
     * remembered, and the sign-in is in the audit log.
     *
     * @param  array{provider: string, uid: string}  $identity  the way in that was used
     *
     * @throws ApiException account_closed
     */
    public static function signedIn(AuditLog $audit, User $user, string $by, array $identity): User
    {
        if ($user->status !== MemberStatus::Active || $user->trashed()) {
            throw new ApiException('account_closed', 'identity::errors.account_closed', 403);
        }

        UserIdentity::query()->updateOrCreate(
            ['provider' => $identity['provider'], 'provider_uid' => $identity['uid']],
            ['user_id' => $user->id, 'last_used_at' => now()],
        );
        $user->forceFill(['last_seen_at' => now()])->save();
        $audit->record('identity.member.signed_in', 'user', $user->id, after: ['by' => $by], actor: Actor::user($user->id));

        return $user;
    }
}
