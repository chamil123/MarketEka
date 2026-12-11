<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Channels;

use App\Modules\Notifications\Models\PushSubscription;
use App\Shared\Messaging\Channel;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Sends a web push (K-4-13, NTF-02) to one subscription: the message encrypted for its browser
 * (RFC 8291), the request signed with our VAPID key (RFC 8292), posted to the browser's push
 * service. Only to the push services in `messaging.push.services`: the endpoint comes from a
 * browser, and the API must never be made to call any other address.
 *
 * A push service that answers 404 or 410 has dropped the subscription (ChannelGone); anything
 * else that is not a success is a failure to count (ChannelFailed).
 */
final class WebPushDriver implements ChannelDriver
{
    public function name(): string
    {
        return 'webpush';
    }

    /**
     * @param  string  $destination  the subscription's public id
     * @param  string  $text  the message: JSON for the service worker (title, body, url, tag, lang)
     */
    public function deliver(Channel $channel, string $destination, string $text): ?string
    {
        $subscription = PushSubscription::query()->where('public_id', $destination)->first()
            ?? throw new ChannelGone('No such push subscription');
        if ($subscription->kind !== 'web' || ! self::accepts($subscription->endpoint) || $subscription->p256dh === null || $subscription->auth === null) {
            // An app's device (K-4-24) is not a browser: web push never goes to it.
            throw new ChannelGone('Not a push service we send to');
        }

        $public = WebPushCrypto::fromBase64url((string) config('messaging.push.public_key'));
        $private = WebPushCrypto::fromBase64url((string) config('messaging.push.private_key'));
        $browserKey = WebPushCrypto::fromBase64url($subscription->p256dh);
        $authSecret = WebPushCrypto::fromBase64url($subscription->auth);
        if ($public === null || $private === null || $browserKey === null || $authSecret === null) {
            throw new ChannelFailed('Push keys missing');
        }

        try {
            $body = WebPushCrypto::encrypt($text, $browserKey, $authSecret);
            $authorization = WebPushCrypto::vapid($subscription->endpoint, (string) config('messaging.push.subject'), $public, $private, now()->addHours(12)->getTimestamp());
        } catch (RuntimeException $e) {
            throw new ChannelFailed($e->getMessage());
        }

        $message = json_decode($text, true);
        $tag = is_array($message) && is_string($message['tag'] ?? null) ? $message['tag'] : $destination;

        try {
            $response = Http::withoutRedirecting()
                ->timeout((int) config('messaging.push.timeout', 5))
                ->withHeaders([
                    'Authorization' => $authorization,
                    'Content-Encoding' => 'aes128gcm',
                    // Kept by the push service while the device is away, for a day at most [A].
                    'TTL' => (string) (int) config('messaging.push.ttl', 86_400),
                    'Urgency' => 'normal',
                    // A newer message about the same page replaces one not yet delivered.
                    'Topic' => substr(WebPushCrypto::base64url(hash('sha256', $tag, true)), 0, 32),
                ])
                ->withBody($body, 'application/octet-stream')
                ->post($subscription->endpoint);
        } catch (ConnectionException $e) {
            throw new ChannelFailed('Push service not reached: '.$e->getMessage());
        }

        if (in_array($response->status(), [404, 410], true)) {
            throw new ChannelGone("Push subscription gone ({$response->status()})");
        }
        if (! $response->successful()) {
            throw new ChannelFailed("Push service answered {$response->status()}");
        }

        // The message's id at the push service, when it gives one.
        $location = $response->header('Location');

        return $location === '' ? null : Str::limit((string) Str::of($location)->afterLast('/'), 128, '');
    }

    /** Whether an endpoint is an https address of a push service we send to (`messaging.push.services`). */
    public static function accepts(string $endpoint): bool
    {
        $url = parse_url($endpoint);
        if (! is_array($url) || ($url['scheme'] ?? '') !== 'https' || ! isset($url['host']) || isset($url['user']) || isset($url['port']) || strlen($endpoint) > 1000) {
            return false;
        }
        $host = strtolower($url['host']);
        foreach ((array) config('messaging.push.services', []) as $service) {
            $service = strtolower((string) $service);
            if ($host === $service || (str_starts_with($service, '*.') && str_ends_with($host, substr($service, 1)))) {
                return true;
            }
        }

        return false;
    }
}
