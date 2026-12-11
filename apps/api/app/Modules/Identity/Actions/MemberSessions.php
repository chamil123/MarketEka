<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Modules\Catalogue\Contracts\Markets;
use App\Modules\Identity\Contracts\DeviceKind;
use App\Modules\Identity\Models\MemberSession;
use App\Modules\Identity\Models\User;
use App\Shared\Audit\Actor;
use App\Shared\Audit\AuditLog;
use App\Shared\Features\Features;
use App\Shared\Http\ApiException;
use App\Shared\Messaging\Channel;
use App\Shared\Messaging\Notifier;
use App\Shared\Messaging\OutboundMessage;
use App\Shared\Time\LocalTime;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Members' signed-in devices (K-1-14, TRS-11, 12 §1.3):
 *
 *   - each sign-in is a row: a website session (its id is kept in the session) or an app token;
 *   - a sign-in from a device the member has not used before, when they already use another one,
 *     is announced to their phone (or, without one, to their verified email: K-1-12), so a person
 *     tricked into reading out a code learns of it;
 *   - the member sees their devices and can sign any other one out, or all of them at once;
 *   - after a fresh code, the device may make sensitive changes for a few minutes (re-verification).
 */
final class MemberSessions
{
    /** Session key that holds the row's public id, for website sessions. */
    public const string SESSION_KEY = 'member_session';

    /** Request attribute that carries the current row, set by TrackMemberSession. */
    public const string ATTRIBUTE = 'identity.member_session';

    /** Activity is written at most this often, so reads stay cheap. */
    private const int TOUCH_EVERY_SECONDS = 300;

    public function __construct(
        private readonly AuditLog $audit,
        private readonly Features $features,
        private readonly Notifier $notifier,
        private readonly Markets $markets,
    ) {}

    /**
     * Signs the member in after a right code or Google's answer: the website in its cookie session,
     * with a new session id; an app with a new token, which is returned (null for the website).
     */
    public function signIn(User $user, Request $request, bool $newAccount, ?string $appName = null, ?string $appDeviceId = null): ?string
    {
        if ($request->hasSession()) {
            Auth::guard('web')->login($user);
            $request->session()->regenerate();
            $this->start($user, $request, $newAccount);

            return null;
        }

        $label = DeviceLabel::fromAppName($appName);
        $issued = $user->createToken($label !== '' ? $label : 'app');
        $this->start($user, $request, $newAccount, (int) $issued->accessToken->getKey(), $appDeviceId, $appName);

        return $issued->plainTextToken;
    }

    /**
     * Records a sign-in. For the website the row's id goes into the (already regenerated) session;
     * for an app, pass the token's id and, when the app has one, its own device id.
     */
    public function start(User $user, Request $request, bool $newAccount, ?int $tokenId = null, ?string $appDeviceId = null, ?string $appName = null): MemberSession
    {
        $web = $tokenId === null;
        $deviceId = $web ? $this->browserId($request) : $appDeviceId;
        $hash = $deviceId === null || $deviceId === '' ? null : self::hash($deviceId);

        $usedBefore = MemberSession::query()->where('user_id', $user->id)->exists();
        $known = $hash !== null && MemberSession::query()->where('user_id', $user->id)->where('device_hash', $hash)->exists();

        $session = $this->record($user, $request, $web ? DeviceKind::Web : DeviceKind::App, $tokenId, $hash, $web ? null : $appName);

        // A first account, or the first device since devices were recorded, is not "new".
        if (! $newAccount && $usedBefore && ! $known) {
            $this->announce($user, $session);
        }

        return $session;
    }

    /**
     * The row of the device making this request, recorded now if it predates device tracking.
     * Null when the member signed it out from another device: the caller then ends the session.
     */
    public function resolve(User $user, Request $request): ?MemberSession
    {
        $token = $user->currentAccessToken();

        if ($token instanceof PersonalAccessToken) {
            $session = MemberSession::query()->where('token_id', $token->id)->first()
                ?? $this->record($user, $request, DeviceKind::App, (int) $token->id, null, $token->name);
        } else {
            $id = $request->hasSession() ? $request->session()->get(self::SESSION_KEY) : null;
            $session = is_string($id) ? MemberSession::query()->where('public_id', $id)->where('user_id', $user->id)->first() : null;
            $session ??= $this->record($user, $request, DeviceKind::Web, null, $this->knownBrowserHash($request), null);
        }

        if ($session->revoked_at !== null) {
            return null;
        }
        if ($session->last_active_at->diffInSeconds(now(), true) >= self::TOUCH_EVERY_SECONDS) {
            $session->forceFill(['last_active_at' => now(), 'ip' => $request->ip()])->save();
        }

        return $session;
    }

    public function current(Request $request): ?MemberSession
    {
        $session = $request->attributes->get(self::ATTRIBUTE);

        return $session instanceof MemberSession ? $session : null;
    }

    /**
     * The member's signed-in devices, the most recently used first.
     *
     * @return Collection<int, MemberSession>
     */
    public function list(User $user): Collection
    {
        return MemberSession::query()->where('user_id', $user->id)->active()
            ->orderByDesc('last_active_at')->orderByDesc('id')->get();
    }

    /**
     * Signs one of the member's other devices out.
     *
     * @throws ApiException not_found, or current_device (use sign-out for this device)
     */
    public function end(User $user, string $publicId, Request $request): void
    {
        $session = MemberSession::query()->where('user_id', $user->id)->where('public_id', $publicId)->active()->first()
            ?? throw new ApiException('not_found', 'errors.not_found', 404);
        if ($session->id === $this->current($request)?->id) {
            throw new ApiException('current_device', 'identity::errors.current_device', 409);
        }

        $this->revoke($session);
        $this->audit->record('identity.session.ended', 'user', $user->id, after: ['device' => $session->device_label, 'kind' => $session->kind->value], actor: Actor::user($user->id));
    }

    /** Signs out every device but this one. Returns how many. */
    public function endOthers(User $user, Request $request): int
    {
        $current = $this->current($request)?->id;
        $others = $this->list($user)->reject(fn (MemberSession $s): bool => $s->id === $current);

        DB::transaction(function () use ($others): void {
            $others->each(fn (MemberSession $s) => $this->revoke($s));
        });
        $this->audit->record('identity.session.ended_others', 'user', $user->id, after: ['count' => $others->count()], actor: Actor::user($user->id));

        return $others->count();
    }

    /**
     * Signs out every device of the member, for staff (K-2-21: a suspension, a ban, or support
     * resetting sessions). The caller records why. Returns how many.
     */
    public function endAll(User $user): int
    {
        $sessions = $this->list($user);
        DB::transaction(function () use ($sessions): void {
            $sessions->each(fn (MemberSession $s) => $this->revoke($s));
        });

        return $sessions->count();
    }

    /** Sign-out on this device. */
    public function endCurrent(Request $request): void
    {
        $session = $this->current($request);
        if ($session !== null) {
            $session->forceFill(['revoked_at' => now()])->save();
        }
    }

    public function markReverified(MemberSession $session): void
    {
        $session->forceFill(['reverified_at' => now()])->save();
    }

    public function recentlyReverified(?MemberSession $session): bool
    {
        $minutes = (int) config('members.reverify_minutes');

        return $session?->reverified_at !== null && $session->reverified_at->greaterThan(now()->subMinutes($minutes));
    }

    private function record(User $user, Request $request, DeviceKind $kind, ?int $tokenId, ?string $hash, ?string $appName): MemberSession
    {
        $session = MemberSession::query()->create([
            'user_id' => $user->id,
            'kind' => $kind,
            'token_id' => $tokenId,
            'device_hash' => $hash,
            'device_label' => $kind === DeviceKind::App ? DeviceLabel::fromAppName($appName) : DeviceLabel::fromUserAgent($request->userAgent()),
            'ip' => $request->ip(),
            'user_agent' => Str::limit((string) $request->userAgent(), 250, ''),
            'created_at' => now(),
            'last_active_at' => now(),
        ]);
        if ($kind === DeviceKind::Web && $request->hasSession()) {
            $request->session()->put(self::SESSION_KEY, $session->public_id);
        }

        return $session;
    }

    private function revoke(MemberSession $session): void
    {
        $session->forceFill(['revoked_at' => now()])->save();
        if ($session->token_id !== null) {
            PersonalAccessToken::query()->whereKey($session->token_id)->delete();
        }
    }

    /** The audit entry, and a message to the member's phone (WhatsApp, else SMS), or else to their verified email. */
    private function announce(User $user, MemberSession $session): void
    {
        $this->audit->record('identity.member.new_device', 'user', $user->id, after: ['device' => $session->device_label, 'kind' => $session->kind->value], actor: Actor::user($user->id));

        $phone = $user->phoneNumber();
        $email = $user->email_verified_at !== null ? $user->email : null;
        if (($phone === null && $email === null) || ! $this->features->enabled('new_device_alerts')) {
            return;
        }

        $params = [
            'device' => $session->device_label !== '' ? $session->device_label : '—',
            'time' => LocalTime::dateTime(now(), $user->locale, $this->markets->default()->timezone),
        ];
        $routes = $phone !== null ? [[Channel::WhatsApp, $phone->e164], [Channel::Sms, $phone->e164]] : [[Channel::Email, (string) $email]];
        foreach ($routes as [$channel, $destination]) {
            if ($this->notifier->send(new OutboundMessage($channel, $destination, 'new_sign_in', $params, $user->locale, userId: $user->id))->sent) {
                return;
            }
        }
    }

    /** This browser's id from its cookie, or a new one, set on the response. */
    private function browserId(Request $request): string
    {
        $name = (string) config('members.device_cookie');
        $id = $request->cookie($name);
        if (is_string($id) && Str::isUlid($id)) {
            return $id;
        }

        $id = (string) Str::ulid();
        Cookie::queue(Cookie::make(
            $name,
            $id,
            (int) config('members.device_cookie_days') * 1440,
            '/',
            config('session.domain'),
            config('session.secure'),
            true,
            false,
            'lax',
        ));

        return $id;
    }

    private function knownBrowserHash(Request $request): ?string
    {
        $id = $request->cookie((string) config('members.device_cookie'));

        return is_string($id) && Str::isUlid($id) ? self::hash($id) : null;
    }

    private static function hash(string $deviceId): string
    {
        return hash_hmac('sha256', 'device|'.$deviceId, (string) config('app.key'));
    }
}
