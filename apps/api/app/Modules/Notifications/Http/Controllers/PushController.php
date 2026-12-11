<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Http\Controllers;

use App\Modules\Identity\Contracts\SignedInDevice;
use App\Modules\Identity\Contracts\SignedInDevices;
use App\Modules\Notifications\Actions\PushDevices;
use App\Shared\Http\ApiException;
use App\Shared\Limits\Limits;
use App\Shared\Limits\TooManyAttempts;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

/**
 * Alerts on this device (K-4-13, NTF-02): the website's switch on the notification centre and
 * saved searches, and an app's registration (K-4-24). Everything is about the device making the
 * request (its sign-in, or the app's token), so a device signed out stops getting alerts, and
 * nobody turns them on for another device.
 */
final class PushController
{
    public function __construct(
        private readonly PushDevices $push,
        private readonly SignedInDevices $devices,
        private readonly Limits $limits,
    ) {}

    /**
     * Whether alerts can be turned on, and whether this device has them on. `key` is the public
     * key the browser subscribes with (`applicationServerKey`); null while web push is off, and
     * the website then offers no switch.
     */
    public function show(Request $request): JsonResponse
    {
        return $this->state($request);
    }

    /**
     * Turns alerts on for this device with its browser's push subscription (`PushSubscription.toJSON()`);
     * again replaces it. Alerts then reach this device while it stays signed in.
     *
     * @throws ValidationException endpoint, keys.p256dh, keys.auth
     * @throws ApiException feature_off (503), push_unsupported (422: a browser whose push service we do not send to)
     * @throws TooManyAttempts push_devices
     */
    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'endpoint' => ['required', 'string', 'max:1000'],
            // base64url, as the browser gives them.
            'keys.p256dh' => ['required', 'string', 'max:200'],
            'keys.auth' => ['required', 'string', 'max:100'],
        ]);
        $this->limits->hit('push_devices', $request);
        $this->push->subscribe(self::member($request), $this->device($request), (string) $data['endpoint'], (string) $data['keys']['p256dh'], (string) $data['keys']['auth']);

        return $this->state($request);
    }

    /**
     * Registers this app device for alerts (K-4-24): its Firebase Cloud Messaging token, Android or
     * iOS; again replaces it (send it whenever Firebase gives a new one). For apps signed in with a
     * token; `app` in the answer says whether registration is open. Sending to apps comes with the
     * apps themselves (K-8-01).
     *
     * @throws ValidationException platform, token
     * @throws ApiException feature_off (503: registration not open), push_unsupported (422)
     * @throws TooManyAttempts push_devices
     */
    public function app(Request $request): JsonResponse
    {
        $data = $request->validate([
            'platform' => ['required', 'string', 'in:android,ios'],
            'token' => ['required', 'string', 'max:4096'],
        ]);
        $this->limits->hit('push_devices', $request);
        $this->push->subscribeApp(self::member($request), $this->device($request), (string) $data['platform'], (string) $data['token']);

        return $this->state($request);
    }

    /**
     * Turns alerts off for this device. 204, also when they were off.
     *
     * @throws TooManyAttempts push_devices
     */
    public function destroy(Request $request): Response
    {
        $this->limits->hit('push_devices', $request);
        $this->push->unsubscribe(self::member($request), $this->device($request));

        return response()->noContent();
    }

    private function state(Request $request): JsonResponse
    {
        return response()->json([
            'data' => [
                'key' => $this->push->key(),
                // This device has alerts on.
                'on' => $this->push->on(self::member($request), $this->device($request)),
                // Apps may register their devices (PUT /me/push/app, K-4-24).
                'app' => $this->push->appsAccepted(),
            ],
        ]);
    }

    private function device(Request $request): SignedInDevice
    {
        return $this->devices->current($request) ?? throw new ApiException('unauthenticated', 'errors.unauthenticated', 401);
    }

    private static function member(Request $request): int
    {
        return (int) $request->user()?->getAuthIdentifier();
    }
}
