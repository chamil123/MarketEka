<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Contracts\PhoneNumber;
use App\Modules\Identity\Models\BlockedNumber;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Models\UserPhone;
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
 * A member adds another number they control (K-2-07, BR5: only verified numbers go on ads): a code
 * to that number, then the number is theirs, and they can also sign in with it. A number belongs
 * to one account at a time (BR1): whether it is on another account is said only after the code
 * proves the person holds it, so the check cannot be used to find out who has an account.
 *
 * A number on the account can sign in to it, so adding one is a sensitive change (12 §1.3): the
 * routes need a fresh code to the member first (`recently-verified`), and the member is told on
 * the number and the address they already had, never only on the new number.
 */
final class AddPhone
{
    public function __construct(
        private readonly OneTimeCodes $codes,
        private readonly AuditLog $audit,
        private readonly Notifier $notifier,
    ) {}

    /**
     * @return array{channel: Channel, expires_in: int, resend_in: int}
     *
     * @throws ApiException phone_already_yours (422), phone_limit (409), feature_off, otp_not_sent
     * @throws TooManyAttempts
     */
    public function sendCode(User $user, PhoneNumber $phone, ?Channel $channel, Request $request): array
    {
        $phones = EloquentMembers::verifiedPhones($user->id);
        foreach ($phones as $owned) {
            if ($owned->e164 === $phone->e164) {
                throw new ApiException('phone_already_yours', 'identity::errors.phone_already_yours', 422, ['phone' => [__('identity::errors.phone_already_yours')]]);
            }
        }
        $max = (int) config('members.max_phones');
        if (count($phones) >= $max) {
            throw new ApiException('phone_limit', 'identity::errors.phone_limit', 409, params: ['max' => $max]);
        }

        return $this->codes->send($phone, $channel, $request, Locale::current(), OneTimeCodes::ADD_PHONE);
    }

    /**
     * @throws ApiException otp_expired (410), otp_wrong (422), phone_taken (409)
     * @throws TooManyAttempts
     */
    public function confirm(User $user, PhoneNumber $phone, string $code, Request $request): UserPhone
    {
        $channel = $this->codes->verify($phone, $code, $request, OneTimeCodes::ADD_PHONE);
        // Where the member could be reached before this number: they hear of it there.
        $before = $user->phoneNumber();

        $added = DB::transaction(function () use ($user, $phone, $channel): UserPhone {
            $active = UserPhone::query()->where('active_e164', $phone->e164)->lockForUpdate()->first();
            if ($active !== null) {
                return $active->user_id === $user->id
                    ? $active
                    : throw new ApiException('phone_taken', 'identity::errors.phone_taken', 409);
            }
            // The number of a banned account whose data was erased (K-4-18): as if still taken.
            if (BlockedNumber::blocks($phone)) {
                throw new ApiException('phone_taken', 'identity::errors.phone_taken', 409);
            }

            // A member who signed up by email or Google has no number yet (K-1-12): their first one
            // becomes the one they sign in with and are reached at.
            $first = $user->primary_phone_id === null;
            $added = UserPhone::query()->create([
                'user_id' => $user->id,
                'e164' => $phone->e164,
                'verified_at' => now(),
                'verified_via' => $channel->value,
                'is_primary' => $first,
            ]);
            if ($first) {
                $user->forceFill(['primary_phone_id' => $added->id])->save();
            }
            // The number in the log is shortened: the log is for what happened, not for contact details.
            $this->audit->record('identity.phone.added', 'user', $user->id, after: ['phone' => self::masked($phone), 'verified_via' => $channel->value], actor: Actor::user($user->id));

            return $added;
        });

        if ($added->wasRecentlyCreated) {
            $this->tell($user, $before, $phone);
        }

        return $added;
    }

    /**
     * Tells the member a number was added: on the number they had (WhatsApp, else SMS) and on
     * their verified email, so someone using a stolen session cannot add a number quietly.
     */
    private function tell(User $user, ?PhoneNumber $before, PhoneNumber $added): void
    {
        $params = ['phone' => self::masked($added)];
        if ($before !== null && $before->e164 !== $added->e164) {
            foreach ([Channel::WhatsApp, Channel::Sms] as $channel) {
                if ($this->notifier->send(new OutboundMessage($channel, $before->e164, 'phone_added', $params, $user->locale, userId: $user->id))->sent) {
                    break;
                }
            }
        }
        if ($user->email !== null && $user->email_verified_at !== null) {
            $this->notifier->send(new OutboundMessage(Channel::Email, $user->email, 'phone_added', $params, $user->locale, userId: $user->id));
        }
    }

    /** "077 *** 4567". */
    private static function masked(PhoneNumber $phone): string
    {
        $national = $phone->national();

        return substr($national, 0, 3).' *** '.substr($national, -4);
    }
}
