<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Actions;

use App\Modules\Identity\Contracts\SignedInDevice;
use App\Modules\Identity\Contracts\SignedInDevices;
use App\Modules\Notifications\Channels\WebPushCrypto;
use App\Modules\Notifications\Channels\WebPushDriver;
use App\Modules\Notifications\Models\PushSubscription;
use App\Shared\Features\Features;
use App\Shared\Http\ApiException;
use App\Shared\I18n\Locale;
use App\Shared\Messaging\Channel;
use App\Shared\Messaging\MessageClass;
use App\Shared\Messaging\Notifier;
use App\Shared\Messaging\OutboundMessage;
use Illuminate\Support\Facades\DB;

/**
 * Alerts on a member's devices by web push (K-4-13, NTF-02; 10 §12):
 *
 *   - a signed-in device turns them on (its browser's subscription) and off. One subscription a
 *     device; a browser handed to another member stops alerting the first;
 *   - a notice goes to every device of the member that is still signed in, through the Notifier
 *     (logged like every message, without its text);
 *   - clean-up: a subscription the push service says is gone goes at once, one that fails
 *     `max_failures` times in a row goes too, and so does a signed-out device's.
 */
final readonly class PushDevices
{
    public function __construct(
        private SignedInDevices $devices,
        private Notifier $notifier,
        private Features $features,
    ) {}

    /** Our public key for the browser to subscribe with, or null while web push is off. */
    public function key(): ?string
    {
        $public = (string) config('messaging.push.public_key');
        $private = (string) config('messaging.push.private_key');

        return $public !== '' && $private !== '' && $this->features->enabled('web_push') ? $public : null;
    }

    /** Whether this device has alerts on. */
    public function on(int $memberId, SignedInDevice $device): bool
    {
        return PushSubscription::query()->where('user_id', $memberId)->where('device_id', $device->id)->exists();
    }

    /**
     * Turns alerts on for this device with its browser's subscription; again replaces it.
     *
     * @throws ApiException feature_off (503), push_unsupported (422: a push service we do not send to, or keys that are not a browser's)
     */
    public function subscribe(int $memberId, SignedInDevice $device, string $endpoint, string $p256dh, string $auth): void
    {
        if ($this->key() === null) {
            throw new ApiException('feature_off', 'errors.feature_off', 503);
        }
        $browserKey = WebPushCrypto::fromBase64url($p256dh);
        $authSecret = WebPushCrypto::fromBase64url($auth);
        if (! WebPushDriver::accepts($endpoint) || $browserKey === null || ! WebPushCrypto::isPublicKey($browserKey) || $authSecret === null || strlen($authSecret) !== 16) {
            throw new ApiException('push_unsupported', 'notifications::errors.push_unsupported', 422);
        }

        $this->keep($memberId, $device, ['kind' => 'web', 'platform' => null, 'endpoint' => $endpoint, 'p256dh' => $p256dh, 'auth' => $auth]);
    }

    /** Whether apps may register their devices for alerts (the `app_push` flag, K-4-24). */
    public function appsAccepted(): bool
    {
        return $this->features->enabled('app_push');
    }

    /**
     * Registers this app device for alerts with its Firebase token (K-4-24); again replaces it.
     * Nothing is sent to app devices until the apps exist (K-8-01): `push()` sends web push only.
     *
     * @param  string  $platform  android or ios
     *
     * @throws ApiException feature_off (503), push_unsupported (422: not a token Firebase gives)
     */
    public function subscribeApp(int $memberId, SignedInDevice $device, string $platform, string $token): void
    {
        if (! $this->appsAccepted()) {
            throw new ApiException('feature_off', 'errors.feature_off', 503);
        }
        if (! in_array($platform, ['android', 'ios'], true) || preg_match('/^[A-Za-z0-9_:\-]{20,4096}$/', $token) !== 1) {
            throw new ApiException('push_unsupported', 'notifications::errors.push_unsupported', 422);
        }

        $this->keep($memberId, $device, ['kind' => 'app', 'platform' => $platform, 'endpoint' => $token, 'p256dh' => null, 'auth' => null]);
    }

    /**
     * Keeps a device's subscription: one a device, one an endpoint (a browser or an app handed to
     * another member stops alerting the first), at most `max_devices` a member.
     *
     * @param  array{kind: string, platform: string|null, endpoint: string, p256dh: string|null, auth: string|null}  $subscription
     */
    private function keep(int $memberId, SignedInDevice $device, array $subscription): void
    {
        $hash = PushSubscription::hashOf($subscription['endpoint']);
        DB::transaction(function () use ($memberId, $device, $subscription, $hash): void {
            // The earlier subscription of this browser or app, or this device's, whoever it was for.
            PushSubscription::query()->where('endpoint_hash', $hash)->orWhere('device_id', $device->id)->delete();
            PushSubscription::query()->create([
                'user_id' => $memberId,
                'device_id' => $device->id,
                ...$subscription,
                'endpoint_hash' => $hash,
                'device_label' => mb_substr($device->label, 0, 64),
            ]);

            // At most `max_devices`: the one that has gone longest without an alert makes room.
            $max = max(1, (int) config('messaging.push.max_devices'));
            $kept = PushSubscription::query()->where('user_id', $memberId)
                ->orderByRaw('COALESCE(last_ok_at, created_at) DESC')->orderByDesc('id')
                ->pluck('id')->all();
            $extra = array_slice($kept, $max);
            if ($extra !== []) {
                PushSubscription::query()->whereIn('id', $extra)->delete();
            }
        });
    }

    /** Turns alerts off for this device. */
    public function unsubscribe(int $memberId, SignedInDevice $device): void
    {
        PushSubscription::query()->where('user_id', $memberId)->where('device_id', $device->id)->delete();
    }

    /**
     * Pushes a notice, already written in the member's language, to each of their signed-in
     * devices with alerts on. Returns how many took it.
     *
     * @param  string  $url  the page it opens, on our website ("/si/messages/01J…")
     * @param  bool  $silent  without sound or vibration: the member's quiet hours (K-4-14)
     */
    public function push(int $memberId, Locale $locale, string $title, string $text, string $url, bool $silent = false): int
    {
        if ($this->key() === null) {
            return 0;
        }
        // Browsers only: app devices are registered (K-4-24), but sending to them comes with the apps (K-8-01).
        $subscriptions = PushSubscription::query()->where('user_id', $memberId)->where('kind', 'web')->get();
        if ($subscriptions->isEmpty()) {
            return 0;
        }

        $signedIn = $this->devices->stillSignedIn($subscriptions->pluck('device_id')->all());
        $sent = 0;
        foreach ($subscriptions as $subscription) {
            if (! in_array($subscription->device_id, $signedIn, true)) {
                $subscription->delete();

                continue;
            }

            $delivery = $this->notifier->send(new OutboundMessage(
                Channel::Push,
                $subscription->public_id,
                'notice_push',
                ['title' => $title, 'text' => $text, 'url' => $url, 'silent' => (int) $silent],
                $locale,
                MessageClass::Transactional,
                $memberId,
            ));

            if ($delivery->sent) {
                $subscription->forceFill(['last_ok_at' => now(), 'failed_count' => 0])->save();
                $sent++;
            } elseif ($delivery->failure === 'gone' || $subscription->failed_count + 1 >= (int) config('messaging.push.max_failures', 3)) {
                $subscription->delete();
            } else {
                $subscription->increment('failed_count');
            }
        }

        return $sent;
    }

    /** Removes the subscriptions of devices no longer signed in (daily). Returns how many. */
    public function clean(): int
    {
        $removed = 0;
        PushSubscription::query()->select(['id', 'device_id'])->chunkById(500, function ($chunk) use (&$removed): void {
            $signedIn = $this->devices->stillSignedIn($chunk->pluck('device_id')->all());
            $ended = $chunk->reject(fn (PushSubscription $s): bool => in_array($s->device_id, $signedIn, true))->pluck('id');
            if ($ended->isNotEmpty()) {
                $removed += PushSubscription::query()->whereIn('id', $ended)->delete();
            }
        });

        return $removed;
    }
}
