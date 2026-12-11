<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Contracts\EmailAddress;
use App\Modules\Identity\Contracts\PhoneNumber;
use App\Modules\Identity\Models\OtpChallenge;
use App\Shared\Audit\Actor;
use App\Shared\Audit\AuditLog;
use App\Shared\Features\Features;
use App\Shared\Http\ApiException;
use App\Shared\I18n\Locale;
use App\Shared\Limits\Limits;
use App\Shared\Limits\TooManyAttempts;
use App\Shared\Messaging\Channel;
use App\Shared\Messaging\Destination;
use App\Shared\Messaging\Notifier;
use App\Shared\Messaging\OutboundMessage;
use App\Shared\Monitoring\Alerts;
use App\Shared\Settings\Settings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * One-time codes, to a mobile number (ACC-01; 10 §11, 12 §1.3) or to an email address (ACC-03,
 * K-1-12), with the same rules:
 *
 *   - 6 digits, valid 5 minutes, single use, stored only as a keyed hash;
 *   - to a number: WhatsApp first, SMS if WhatsApp fails or the person asks for SMS; to an
 *     address: by email. Each channel has a kill switch (flags otp_whatsapp, otp_sms, otp_email);
 *   - a new code to the same number or address after 30 s, then 60 s, then every 5 minutes, and
 *     only the newest code works;
 *   - limits per number or address and per IP address (config/limits.php otp_send), three wrong
 *     codes then a 10-minute wait (otp_verify), and an alert when more codes go out in an hour
 *     than the setting otp_alert_per_hour (SMS pumping).
 *
 * A code is never sent as a link, by any channel (BR11): the person types it on the site.
 */
final class OneTimeCodes
{
    public const int LENGTH = 6;

    public const int LIFETIME = 300;

    public const int ATTEMPTS = 3;

    /** Seconds to wait before each further code to a number: after the 1st, 2nd and 3rd and later. */
    public const array RESEND_AFTER = [30, 60, 300];

    /** Codes sent in this window count towards the next wait. */
    private const int RESEND_WINDOW = 3600;

    /** What a code is for: signing in, confirming it is the member before a sensitive change, or adding a number or an address. */
    public const string SIGN_IN = 'sign_in';

    public const string REVERIFY = 'reverify';

    public const string ADD_PHONE = 'add_phone';

    public const string ADD_EMAIL = 'add_email';

    public function __construct(
        private readonly Notifier $notifier,
        private readonly Limits $limits,
        private readonly Features $features,
        private readonly Settings $settings,
        private readonly AuditLog $audit,
        private readonly Alerts $alerts,
    ) {}

    /**
     * Sends a new code to a mobile number.
     *
     * @return array{channel: Channel, expires_in: int, resend_in: int}
     *
     * @throws TooManyAttempts when a limit or the wait between codes says no
     * @throws ApiException when no channel is on (feature_off) or no channel delivered (otp_not_sent)
     */
    public function send(PhoneNumber $phone, ?Channel $preferred, Request $request, Locale $locale, string $purpose = self::SIGN_IN): array
    {
        $order = $preferred === Channel::Sms ? [Channel::Sms, Channel::WhatsApp] : [Channel::WhatsApp, Channel::Sms];

        return $this->issue($phone->e164, $order, 'otp', $request, $locale, $purpose);
    }

    /**
     * Sends a new code to an email address (K-1-12).
     *
     * @return array{channel: Channel, expires_in: int, resend_in: int}
     *
     * @throws TooManyAttempts when a limit or the wait between codes says no
     * @throws ApiException feature_off (codes by email switched off), otp_not_sent
     */
    public function sendEmail(EmailAddress $email, Request $request, Locale $locale, string $purpose = self::SIGN_IN): array
    {
        return $this->issue($email->address, [Channel::Email], 'otp_email', $request, $locale, $purpose);
    }

    /**
     * Checks a code sent to a number, and uses it up when it is right.
     *
     * @return Channel the channel the code went by (the number is then verified by it)
     *
     * @throws TooManyAttempts after three wrong codes, for 10 minutes
     * @throws ApiException otp_expired (no live code) or otp_wrong (with the tries left)
     */
    public function verify(PhoneNumber $phone, string $code, Request $request, string $purpose = self::SIGN_IN): Channel
    {
        return $this->check($phone->e164, $code, $request, $purpose);
    }

    /**
     * Checks a code sent to an email address, and uses it up when it is right.
     *
     * @throws TooManyAttempts after three wrong codes, for 10 minutes
     * @throws ApiException otp_expired (no live code) or otp_wrong (with the tries left)
     */
    public function verifyEmail(EmailAddress $email, string $code, Request $request, string $purpose = self::SIGN_IN): void
    {
        $this->check($email->address, $code, $request, $purpose);
    }

    /** Seconds until another code may go to this number or address (0 = now). */
    public function waitBeforeNext(string $destinationHash): int
    {
        $recent = OtpChallenge::query()
            ->where('destination_hash', $destinationHash)->whereNotNull('channel')->whereNull('consumed_at')
            ->where('created_at', '>=', now()->subSeconds(self::RESEND_WINDOW))
            ->orderByDesc('id')->get(['created_at']);
        if ($recent->isEmpty()) {
            return 0;
        }

        $gap = self::RESEND_AFTER[min($recent->count() - 1, count(self::RESEND_AFTER) - 1)];
        $since = (int) $recent->first()->created_at?->diffInSeconds(now(), true);

        return max(0, $gap - $since);
    }

    /**
     * @param  list<Channel>  $order  the channels to try, in order, while they are switched on
     * @return array{channel: Channel, expires_in: int, resend_in: int}
     *
     * @throws TooManyAttempts
     * @throws ApiException feature_off, otp_not_sent
     */
    private function issue(string $destination, array $order, string $template, Request $request, Locale $locale, string $purpose): array
    {
        $hash = Destination::hash($destination);
        // One send at a time per destination: parallel requests would otherwise all pass the wait
        // between codes while the first is still with the provider (security review, 9 Dec 2026).
        $lock = Cache::lock('otp-send:'.$hash, 30);
        if (! $lock->get()) {
            throw new TooManyAttempts('otp_resend', self::RESEND_AFTER[0]);
        }

        try {
            return $this->issueLocked($hash, $destination, $order, $template, $request, $locale, $purpose);
        } finally {
            $lock->release();
        }
    }

    /**
     * @param  list<Channel>  $order
     * @return array{channel: Channel, expires_in: int, resend_in: int}
     *
     * @throws TooManyAttempts
     * @throws ApiException feature_off, otp_not_sent
     */
    private function issueLocked(string $hash, string $destination, array $order, string $template, Request $request, Locale $locale, string $purpose): array
    {
        $this->limits->check('otp_send', $request, $destination);
        if (($wait = $this->waitBeforeNext($hash)) > 0) {
            throw new TooManyAttempts('otp_resend', $wait);
        }
        // Counted before the provider is asked, so a burst from many addresses cannot pass the
        // address-wide rule together; a code that then fails to go out still counts [A].
        $this->limits->take('otp_send', $request, $destination);

        $channels = array_values(array_filter($order, fn (Channel $c): bool => $this->features->enabled('otp_'.$c->value)));
        if ($channels === []) {
            throw new ApiException('feature_off', 'errors.feature_off', 503);
        }

        $code = str_pad((string) random_int(0, 10 ** self::LENGTH - 1), self::LENGTH, '0', STR_PAD_LEFT);
        $challenge = OtpChallenge::query()->create([
            'destination_hash' => $hash,
            'code_hash' => self::hashCode($hash, $code),
            'purpose' => $purpose,
            'expires_at' => now()->addSeconds(self::LIFETIME),
            'ip' => $request->ip(),
            'created_at' => now(),
        ]);

        $params = ['code' => $code, 'minutes' => intdiv(self::LIFETIME, 60)];
        foreach ($channels as $channel) {
            $delivery = $this->notifier->send(new OutboundMessage($channel, $destination, $template, $params, $locale));
            if ($delivery->sent) {
                $challenge->forceFill(['channel' => $channel->value, 'cost_minor' => $delivery->costMinor])->save();
                break;
            }
        }
        if ($challenge->channel === null) {
            $challenge->delete();

            throw new ApiException('otp_not_sent', 'identity::errors.otp_not_sent', 503);
        }

        // Only the newest code works.
        OtpChallenge::query()->where('destination_hash', $hash)->where('purpose', $purpose)->where('id', '<', $challenge->id)
            ->whereNull('consumed_at')->where('expires_at', '>', now())->update(['expires_at' => now()]);

        $this->watchVolume();

        return ['channel' => Channel::from($challenge->channel), 'expires_in' => self::LIFETIME, 'resend_in' => $this->waitBeforeNext($hash)];
    }

    /**
     * @throws TooManyAttempts
     * @throws ApiException otp_expired, otp_wrong
     */
    private function check(string $destination, string $code, Request $request, string $purpose): Channel
    {
        $hash = Destination::hash($destination);
        // Counted before comparing, successes too (cleared below): parallel guesses each take a try.
        $this->limits->take('otp_verify', $request, $destination);

        $challenge = OtpChallenge::query()
            ->where('destination_hash', $hash)->where('purpose', $purpose)
            ->whereNull('consumed_at')->where('expires_at', '>', now())->where('attempts', '<', self::ATTEMPTS)
            ->orderByDesc('id')->first();
        if ($challenge === null) {
            throw new ApiException('otp_expired', 'identity::errors.otp_expired', 410, ['code' => [__('identity::errors.otp_expired')]]);
        }

        // Claim one of the code's three tries before comparing, in one statement: thirty parallel
        // guesses get three tries between them, not three each (security review, 9 Dec 2026).
        $claimed = OtpChallenge::query()->whereKey($challenge->id)->whereNull('consumed_at')
            ->where('attempts', '<', self::ATTEMPTS)->increment('attempts');
        if ($claimed !== 1) {
            throw new ApiException('otp_expired', 'identity::errors.otp_expired', 410, ['code' => [__('identity::errors.otp_expired')]]);
        }

        $code = preg_replace('/\s+/', '', $code) ?? '';
        if (! hash_equals($challenge->code_hash, self::hashCode($hash, $code))) {
            $left = self::ATTEMPTS - (int) OtpChallenge::query()->whereKey($challenge->id)->value('attempts');
            if ($left <= 0) {
                $this->audit->record('identity.otp.locked', after: ['destination' => substr($hash, 0, 12)], actor: Actor::guest());
            }
            [$key, $params] = $left > 0 ? ['identity::errors.otp_wrong', ['count' => $left]] : ['identity::errors.otp_no_tries_left', []];
            $message = $left > 0 ? trans_choice($key, $left, $params) : __($key);

            throw new ApiException('otp_wrong', $key, 422, ['code' => [$message]], $params);
        }

        // Single use, even when two requests race with the same code.
        $used = OtpChallenge::query()->whereKey($challenge->id)->whereNull('consumed_at')->update(['consumed_at' => now()]);
        if ($used !== 1) {
            throw new ApiException('otp_expired', 'identity::errors.otp_expired', 410, ['code' => [__('identity::errors.otp_expired')]]);
        }
        $this->limits->clear('otp_verify', $request, $destination);

        return Channel::from((string) $challenge->channel);
    }

    /** An alert when more codes go out in an hour than the setting allows (SMS pumping, 12 §1.3). */
    private function watchVolume(): void
    {
        $threshold = (int) $this->settings->get('otp_alert_per_hour');
        $count = OtpChallenge::query()->whereNotNull('channel')->where('created_at', '>=', now()->subHour())->count();

        if ($threshold > 0 && $count >= $threshold && Cache::add('otp-volume-alerted', true, 3600)) {
            $this->alerts->raise('otp_volume', 'One-time codes sent in the last hour reached the alert threshold', ['count' => $count, 'threshold' => $threshold]);
            $this->audit->record('identity.otp.volume_alert', after: ['count' => $count, 'threshold' => $threshold], actor: Actor::system());
        }
    }

    private static function hashCode(string $destinationHash, string $code): string
    {
        return hash_hmac('sha256', $destinationHash.'|'.$code, (string) config('app.key'));
    }
}
