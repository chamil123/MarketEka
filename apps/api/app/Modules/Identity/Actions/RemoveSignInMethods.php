<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Contracts\PhoneNumber;
use App\Modules\Identity\Events\MemberPhoneRemoved;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Models\UserIdentity;
use App\Modules\Identity\Models\UserPhone;
use App\Shared\Audit\Actor;
use App\Shared\Audit\ActorType;
use App\Shared\Audit\AuditLog;
use App\Shared\Http\ApiException;
use App\Shared\I18n\Text;
use App\Shared\Messaging\Channel;
use App\Shared\Messaging\Notifier;
use App\Shared\Messaging\OutboundMessage;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Taking a way in off an account (security review, 9 Dec 2026; K-1-12 "removing an address"):
 * a number, or the email address with the Google sign-in that goes through it.
 *
 *   - By the member, after a fresh code (`recently-verified` on the routes). They keep at least
 *     one way to sign in: a number, or a verified email address [A].
 *   - A number by staff (users.sessions_reset, with a reason): a number that changed hands, so
 *     its new holder can use it. Staff may release the last number [A].
 *
 * Google sign-in is bound to the email address (GoogleSignIn links a Google account only through
 * the same address), so it goes with the address and has no separate switch [A].
 *
 * The member is told on what they keep and on what was removed, never only on one of them, so a
 * stolen session cannot quietly take the member's own number off. A removed number is free for
 * another account, and leaves the member's ads (MemberPhoneRemoved).
 */
final class RemoveSignInMethods
{
    public function __construct(
        private readonly AuditLog $audit,
        private readonly Notifier $notifier,
    ) {}

    /**
     * @throws ApiException phone_not_found (404), last_sign_in (409)
     */
    public function removePhone(User $user, PhoneNumber $phone): void
    {
        $owned = self::owned($user, $phone);
        if (count(EloquentMembers::verifiedPhones($user->id)) === 1 && ! self::hasVerifiedEmail($user)) {
            throw new ApiException('last_sign_in', 'identity::errors.last_sign_in', 409);
        }

        $this->release($user, $owned, 'identity.phone.removed', Actor::user($user->id), null);
    }

    /**
     * Staff release a number from an account, with a reason.
     *
     * @throws ApiException not_found, phone_not_found (404)
     * @throws ValidationException reason shorter than 10 characters
     */
    public function releasePhone(int $memberId, string $typed, int $staffId, string $reason): void
    {
        $reason = Text::normalize($reason);
        if (Text::length($reason) < 10) {
            throw ValidationException::withMessages(['reason' => __('identity::errors.reason_required')]);
        }
        $user = User::query()->find($memberId) ?? throw new ApiException('not_found', 'errors.not_found', 404);
        $phone = PhoneNumber::parse($typed) ?? throw new ApiException('phone_not_found', 'identity::errors.phone_not_found', 404);

        $this->release($user, self::owned($user, $phone), 'identity.phone.released', Actor::staff($staffId), $reason);
    }

    /**
     * The member's email address goes, and with it every sign-in through it (by a code to it, by
     * Google). A number must stay.
     *
     * @throws ApiException no_email (404), last_sign_in (409)
     */
    public function removeEmail(User $user): User
    {
        if ($user->email === null) {
            throw new ApiException('no_email', 'identity::errors.no_email', 404);
        }
        if (EloquentMembers::verifiedPhones($user->id) === []) {
            throw new ApiException('last_sign_in', 'identity::errors.last_sign_in', 409);
        }
        $old = (string) $user->email;
        $wasVerified = $user->email_verified_at !== null;

        DB::transaction(function () use ($user): void {
            $user->forceFill(['email' => null, 'email_verified_at' => null])->save();
            UserIdentity::query()->where('user_id', $user->id)->whereIn('provider', ['email', 'google'])->delete();
            $this->audit->record('identity.email.removed', 'user', $user->id, actor: Actor::user($user->id));
        });

        $this->tellPhones($user, [], 'email_removed', []);
        if ($wasVerified) {
            $this->notifier->send(new OutboundMessage(Channel::Email, $old, 'email_removed', [], $user->locale, userId: $user->id));
        }

        return $user;
    }

    private function release(User $user, UserPhone $owned, string $action, Actor $actor, ?string $reason): void
    {
        $removed = $owned->e164;
        $masked = self::masked($removed);

        DB::transaction(function () use ($user, $owned, $action, $actor, $reason, $masked): void {
            $owned->forceFill(['released_at' => now(), 'is_primary' => false])->save();
            if ($user->primary_phone_id === $owned->id) {
                $next = UserPhone::query()->where('user_id', $user->id)->whereNull('released_at')->whereNotNull('verified_at')->orderBy('id')->first();
                $next?->forceFill(['is_primary' => true])->save();
                $user->forceFill(['primary_phone_id' => $next?->id])->save();
            }
            // The number in the log is shortened: the log is for what happened, not for contact details.
            $this->audit->record($action, 'user', $user->id, after: ['phone' => $masked], reason: $reason, actor: $actor);
            event(new MemberPhoneRemoved($user->id, $owned->id));
        });

        // Staff say why; a member who did it themselves is asked whether it was them.
        $template = $actor->type === ActorType::Staff ? 'phone_released' : 'phone_removed';
        $params = ['phone' => $masked];
        $this->tellPhones($user, [$removed], $template, $params);
        if (self::hasVerifiedEmail($user)) {
            $this->notifier->send(new OutboundMessage(Channel::Email, (string) $user->email, $template, $params, $user->locale, userId: $user->id));
        }
    }

    /**
     * Tells the member on the number they are reached at now and on any number just removed
     * (WhatsApp, else SMS; never a link).
     *
     * @param  list<string>  $also  E.164 numbers
     * @param  array<string, string>  $params
     */
    private function tellPhones(User $user, array $also, string $template, array $params): void
    {
        $user->unsetRelation('primaryPhone');
        $numbers = array_values(array_unique(array_filter([$user->phoneNumber()?->e164, ...$also])));
        foreach ($numbers as $e164) {
            foreach ([Channel::WhatsApp, Channel::Sms] as $channel) {
                if ($this->notifier->send(new OutboundMessage($channel, $e164, $template, $params, $user->locale, userId: $user->id))->sent) {
                    break;
                }
            }
        }
    }

    /** @throws ApiException phone_not_found */
    private static function owned(User $user, PhoneNumber $phone): UserPhone
    {
        return UserPhone::query()->where('user_id', $user->id)->where('e164', $phone->e164)->whereNull('released_at')->whereNotNull('verified_at')->first()
            ?? throw new ApiException('phone_not_found', 'identity::errors.phone_not_found', 404);
    }

    private static function hasVerifiedEmail(User $user): bool
    {
        return $user->email !== null && $user->email_verified_at !== null;
    }

    /** "077 *** 4567". */
    private static function masked(string $e164): string
    {
        $national = (string) PhoneNumber::parse($e164)?->national();

        return substr($national, 0, 3).' *** '.substr($national, -4);
    }
}
