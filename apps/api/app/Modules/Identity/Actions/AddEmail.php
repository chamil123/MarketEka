<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Contracts\EmailAddress;
use App\Modules\Identity\Models\BlockedNumber;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Models\UserIdentity;
use App\Shared\Audit\Actor;
use App\Shared\Audit\AuditLog;
use App\Shared\Http\ApiException;
use App\Shared\I18n\Locale;
use App\Shared\Limits\TooManyAttempts;
use App\Shared\Messaging\Channel;
use App\Shared\Messaging\Notifier;
use App\Shared\Messaging\OutboundMessage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * A member adds an email address, or replaces theirs (K-1-12): a code to the address, then it is
 * theirs. They can then sign in with it, and notices by email reach it (K-2-22).
 *
 *   - Adding or replacing an address is a sensitive change (12 §1.3): the address can sign in to
 *     the account, so it needs a fresh code to the member first (re-verification), even for the
 *     first address (security review, 9 Dec 2026: before, a stolen session could add one). The
 *     old address and the member's phone are told (12 §1.3: "phone or email change ... always
 *     announced"); the phone without the address, as SMS and WhatsApp carry no address (BR11).
 *   - An address belongs to one account (11 §3: unique). Whether it is on another account is said
 *     only after the code proves the person holds it, as for phones (K-2-07).
 */
final class AddEmail
{
    public function __construct(
        private readonly OneTimeCodes $codes,
        private readonly MemberSessions $sessions,
        private readonly Notifier $notifier,
        private readonly AuditLog $audit,
    ) {}

    /**
     * @return array{channel: Channel, expires_in: int, resend_in: int}
     *
     * @throws ApiException email_already_yours (422), reverification_required (403), feature_off, otp_not_sent
     * @throws TooManyAttempts
     */
    public function sendCode(User $user, EmailAddress $email, Request $request): array
    {
        if (self::verifiedEmail($user) === $email->address) {
            throw new ApiException('email_already_yours', 'identity::errors.email_already_yours', 422, ['email' => [__('identity::errors.email_already_yours')]]);
        }
        $this->requireReverification($user, $request);

        return $this->codes->sendEmail($email, $request, Locale::current(), OneTimeCodes::ADD_EMAIL);
    }

    /**
     * @throws ApiException otp_expired (410), otp_wrong (422), email_taken (409), reverification_required (403)
     * @throws TooManyAttempts
     */
    public function confirm(User $user, EmailAddress $email, string $code, Request $request): User
    {
        $this->requireReverification($user, $request);
        $this->codes->verifyEmail($email, $code, $request, OneTimeCodes::ADD_EMAIL);
        $old = self::verifiedEmail($user);
        if ($old === $email->address) {
            return $user;
        }

        DB::transaction(function () use ($user, $email, $old): void {
            $owner = User::query()->withTrashed()->where('email', $email->address)->lockForUpdate()->first();
            // On another account, or the address of a banned account whose data was erased (K-4-18).
            if (($owner !== null && $owner->id !== $user->id) || BlockedNumber::blocks($email)) {
                throw new ApiException('email_taken', 'identity::errors.email_taken', 409);
            }

            $user->forceFill(['email' => $email->address, 'email_verified_at' => now()])->save();
            // A Google link was made for the old address: it goes with it, so a link someone else
            // made cannot outlive the member replacing the address (security review, 9 Dec 2026).
            UserIdentity::query()->where('user_id', $user->id)->whereIn('provider', ['email', 'google'])->delete();
            UserIdentity::query()->create(['user_id' => $user->id, 'provider' => 'email', 'provider_uid' => $email->address]);

            // The log keeps what happened, with the addresses shortened.
            $after = ['email' => self::masked($email->address)];
            $old === null
                ? $this->audit->record('identity.email.added', 'user', $user->id, after: $after, actor: Actor::user($user->id))
                : $this->audit->record('identity.email.changed', 'user', $user->id, before: ['email' => self::masked($old)], after: $after, actor: Actor::user($user->id));
        });

        if ($old !== null) {
            $this->notifier->send(new OutboundMessage(Channel::Email, $old, 'email_changed', ['email' => self::masked($email->address)], $user->locale, userId: $user->id));
        }
        $phone = $user->phoneNumber();
        if ($phone !== null) {
            foreach ([Channel::WhatsApp, Channel::Sms] as $channel) {
                if ($this->notifier->send(new OutboundMessage($channel, $phone->e164, 'email_set', [], $user->locale, userId: $user->id))->sent) {
                    break;
                }
            }
        }

        return $user;
    }

    /** "d•••@gmail.com". */
    public static function masked(string $address): string
    {
        $at = (int) strrpos($address, '@');

        return mb_substr($address, 0, 1).'•••'.substr($address, $at);
    }

    private static function verifiedEmail(User $user): ?string
    {
        return $user->email_verified_at !== null ? $user->email : null;
    }

    /**
     * @throws ApiException reverification_required
     */
    private function requireReverification(User $user, Request $request): void
    {
        if (! $this->sessions->recentlyReverified($this->sessions->current($request))) {
            throw new ApiException('reverification_required', 'identity::errors.reverification_required', 403);
        }
    }
}
