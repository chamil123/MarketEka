<?php

declare(strict_types=1);

use App\Modules\Identity\Models\MemberSession;
use App\Modules\Identity\Models\User;
use App\Modules\Notifications\Actions\Inbox;
use App\Modules\Notifications\Channels\ArrayDriver;
use App\Modules\Notifications\Channels\WebPushCrypto;
use App\Modules\Notifications\Contracts\NoticeType;
use App\Modules\Notifications\Models\OutboundMessageLog;
use App\Modules\Notifications\Models\PushSubscription;
use App\Shared\I18n\Locale;
use App\Shared\Messaging\Channel;
use App\Shared\Messaging\MessageClass;
use App\Shared\Messaging\Notifier;
use App\Shared\Messaging\OutboundMessage;
use Illuminate\Http\Client\Request as SentRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/*
 * Alerts on a member's devices by web push (K-4-13, NTF-02): turning them on and off for this
 * device, what a notice pushes, the real request to a push service, and the clean-up of
 * subscriptions that are gone, keep failing, or belong to a signed-out device.
 */

const PUSH_ENDPOINT = 'https://fcm.googleapis.com/fcm/send/device-one:APA91b';

beforeEach(function (): void {
    $this->vapid = WebPushCrypto::newKeyPair();
    config([
        'messaging.push.public_key' => WebPushCrypto::base64url($this->vapid['public']),
        'messaging.push.private_key' => WebPushCrypto::base64url($this->vapid['private']),
    ]);
    // The browser's own keys, as PushSubscription.toJSON() gives them.
    $this->browser = WebPushCrypto::newKeyPair();
    $this->authSecret = random_bytes(16);
    actAs('+94770000001');
    $this->me = User::query()->orderByDesc('id')->firstOrFail();
});

/** @return array{endpoint: string, keys: array{p256dh: string, auth: string}} */
function browserSubscription(string $endpoint = PUSH_ENDPOINT): array
{
    return ['endpoint' => $endpoint, 'keys' => [
        'p256dh' => WebPushCrypto::base64url(test()->browser['public']),
        'auth' => WebPushCrypto::base64url(test()->authSecret),
    ]];
}

function turnPushOn(string $endpoint = PUSH_ENDPOINT): PushSubscription
{
    test()->putJson('/api/v1/me/push', browserSubscription($endpoint))->assertOk()->assertJsonPath('data.on', true);

    return PushSubscription::query()->where('endpoint_hash', PushSubscription::hashOf($endpoint))->firstOrFail();
}

function searchAlertFor(User $member): void
{
    app(Inbox::class)->notify($member->id, NoticeType::SearchAlert, ['search' => 1, 'title' => '“axio” · Cars', 'count' => 2, 'path' => '/ads/cars?q=axio']);
}

/** @return list<array{channel: string, destination: string, text: string}> */
function pushesSent(): array
{
    return array_values(array_filter(ArrayDriver::$sent, static fn (array $sent): bool => $sent['channel'] === 'push'));
}

/** What the browser reads: the message decrypted with its own key (RFC 8291, from the receiving side). */
function webPushOpened(string $body, array $browser, string $authSecret): string
{
    $pem = static fn (string $label, string $der): string => "-----BEGIN {$label}-----\n".chunk_split(base64_encode($der), 64, "\n")."-----END {$label}-----\n";
    $salt = substr($body, 0, 16);
    $length = ord($body[20]);
    $sender = substr($body, 21, $length);
    $cipher = substr($body, 21 + $length, -16);

    $shared = openssl_pkey_derive(
        openssl_pkey_get_public($pem('PUBLIC KEY', hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200').$sender)),
        openssl_pkey_get_private($pem('EC PRIVATE KEY', hex2bin('30310201010420').$browser['private'].hex2bin('a00a06082a8648ce3d030107'))),
        32,
    );
    $ikm = hash_hmac('sha256', "WebPush: info\0".$browser['public'].$sender."\x01", hash_hmac('sha256', (string) $shared, $authSecret, true), true);
    $prk = hash_hmac('sha256', $ikm, $salt, true);
    $plain = openssl_decrypt($cipher, 'aes-128-gcm', substr(hash_hmac('sha256', "Content-Encoding: aes128gcm\0\x01", $prk, true), 0, 16), OPENSSL_RAW_DATA, substr(hash_hmac('sha256', "Content-Encoding: nonce\0\x01", $prk, true), 0, 12), substr($body, -16));

    return substr(rtrim((string) $plain, "\0"), 0, -1);
}

it('tells the website the key to subscribe with and whether this device has alerts on', function (): void {
    $this->getJson('/api/v1/me/push')->assertOk()
        ->assertExactJson(['data' => ['key' => WebPushCrypto::base64url($this->vapid['public']), 'on' => false, 'app' => false]]);

    // Without keys, or with the flag off, there is nothing to turn on.
    config(['messaging.push.private_key' => null]);
    $this->getJson('/api/v1/me/push')->assertOk()->assertJsonPath('data.key', null);
    config(['messaging.push.private_key' => WebPushCrypto::base64url($this->vapid['private']), 'features.web_push.default' => false]);
    $this->getJson('/api/v1/me/push')->assertOk()->assertJsonPath('data.key', null);
    $this->putJson('/api/v1/me/push', browserSubscription())->assertStatus(503)->assertJsonPath('error.code', 'feature_off');
});

it('is for signed-in members only', function (): void {
    $this->flushSession();
    app('auth')->forgetGuards();

    $this->getJson('/api/v1/me/push')->assertUnauthorized();
    $this->putJson('/api/v1/me/push', browserSubscription())->assertUnauthorized();
});

it('turns alerts on for this device, keeping the browser keys encrypted', function (): void {
    $subscription = turnPushOn();
    $device = MemberSession::query()->where('user_id', $this->me->id)->latest('id')->firstOrFail();

    expect($subscription->user_id)->toBe($this->me->id)
        ->and($subscription->device_id)->toBe($device->public_id)
        ->and($subscription->p256dh)->toBe(WebPushCrypto::base64url($this->browser['public']))
        ->and(DB::table('push_subscriptions')->value('p256dh'))->not->toContain(WebPushCrypto::base64url($this->browser['public']))
        ->and(DB::table('push_subscriptions')->value('auth'))->not->toContain(WebPushCrypto::base64url($this->authSecret));
    $this->getJson('/api/v1/me/push')->assertJsonPath('data.on', true);

    // Again from the same device: one subscription, the new one.
    turnPushOn('https://fcm.googleapis.com/fcm/send/device-one:renewed');
    expect(PushSubscription::query()->count())->toBe(1)
        ->and(PushSubscription::query()->value('endpoint'))->toBe('https://fcm.googleapis.com/fcm/send/device-one:renewed');

    $this->deleteJson('/api/v1/me/push')->assertNoContent();
    $this->getJson('/api/v1/me/push')->assertJsonPath('data.on', false);
    expect(PushSubscription::query()->count())->toBe(0);
});

it('takes only push services it sends to, and keys that are a browser\'s', function (string $endpoint, ?string $p256dh): void {
    $body = browserSubscription($endpoint);
    if ($p256dh !== null) {
        $body['keys']['p256dh'] = $p256dh;
    }

    $this->putJson('/api/v1/me/push', $body)->assertStatus(422)->assertJsonPath('error.code', 'push_unsupported');
    expect(PushSubscription::query()->count())->toBe(0);
})->with([
    'our own network' => ['https://127.0.0.1/push', null],
    'a site that is not a push service' => ['https://push.example.com/send/1', null],
    'a look-alike host' => ['https://fcm.googleapis.com.example.com/send/1', null],
    'plain http' => ['http://fcm.googleapis.com/fcm/send/1', null],
    'another port' => ['https://fcm.googleapis.com:8443/fcm/send/1', null],
    'not a key' => [PUSH_ENDPOINT, 'BAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA'],
]);

it('accepts the push services of the major browsers', function (string $endpoint): void {
    $this->putJson('/api/v1/me/push', browserSubscription($endpoint))->assertOk();
})->with([
    'https://fcm.googleapis.com/fcm/send/abc',
    'https://updates.push.services.mozilla.com/wpush/v2/abc',
    'https://web.push.apple.com/QGabc',
    'https://wns2-par02p.notify.windows.com/w/?token=abc',
]);

it('asks for the subscription it needs', function (): void {
    $this->putJson('/api/v1/me/push', ['endpoint' => PUSH_ENDPOINT])->assertStatus(422)
        ->assertJsonPath('error.code', 'validation_failed');
});

it('moves a browser to the member now signed in on it', function (): void {
    turnPushOn();
    actAs('+94770000002');
    $other = User::query()->orderByDesc('id')->firstOrFail();
    turnPushOn();

    expect(PushSubscription::query()->count())->toBe(1)
        ->and(PushSubscription::query()->value('user_id'))->toBe($other->id);
});

it('keeps at most `max_devices` a member, dropping the one unused longest', function (): void {
    config(['messaging.push.max_devices' => 2]);
    turnPushOn('https://fcm.googleapis.com/fcm/send/first');
    $this->travel(1)->minutes();
    actAs('+94770000001');
    turnPushOn('https://fcm.googleapis.com/fcm/send/second');
    $this->travel(1)->minutes();
    actAs('+94770000001');
    turnPushOn('https://fcm.googleapis.com/fcm/send/third');

    expect(PushSubscription::query()->orderBy('id')->pluck('endpoint')->all())
        ->toBe(['https://fcm.googleapis.com/fcm/send/second', 'https://fcm.googleapis.com/fcm/send/third']);
});

it('pushes a notice to the device in the member\'s language, opening its page', function (): void {
    // Midday in Sri Lanka: not in quiet hours (K-4-14).
    $this->travelTo(now()->setTimezone('Asia/Colombo')->setTime(12, 0)->utc());
    $subscription = turnPushOn();
    searchAlertFor($this->me);

    $pushes = pushesSent();
    expect($pushes)->toHaveCount(1)
        ->and($pushes[0]['destination'])->toBe($subscription->public_id)
        ->and(json_decode($pushes[0]['text'], true))->toBe([
            'title' => 'New ads for your saved search',
            'body' => '2 new ads for “axio” · Cars since your last alert.',
            'url' => '/en/ads/cars?q=axio',
            'tag' => '/en/ads/cars?q=axio',
            'lang' => 'en',
            'silent' => false,
        ]);

    $log = OutboundMessageLog::query()->where('channel', 'push')->sole();
    expect($log->status)->toBe('sent')
        ->and($log->template)->toBe('notice_push')
        ->and($log->user_id)->toBe($this->me->id)
        ->and($subscription->fresh()?->last_ok_at)->not->toBeNull();
});

it('does not push the acknowledgement of a report the member has just sent', function (): void {
    turnPushOn();
    app(Inbox::class)->notify($this->me->id, NoticeType::ReportReceived, ['reference' => 'R1', 'listing' => '01JAD']);

    expect(pushesSent())->toBe([]);
});

it('stops alerting a device once it is signed out, and removes its subscription', function (): void {
    $subscription = turnPushOn();
    $this->postJson('/api/v1/auth/logout', [], fromWebsite())->assertSuccessful();

    searchAlertFor($this->me);

    expect(pushesSent())->toBe([])
        ->and(PushSubscription::query()->find($subscription->id))->toBeNull();
});

it('removes a subscription the push service says is gone', function (): void {
    $subscription = turnPushOn();
    ArrayDriver::$gone = [$subscription->public_id];

    searchAlertFor($this->me);

    expect(PushSubscription::query()->count())->toBe(0)
        ->and(OutboundMessageLog::query()->where('channel', 'push')->value('failure'))->toBe('gone');
});

it('removes a subscription after `max_failures` failures in a row', function (): void {
    $subscription = turnPushOn();
    ArrayDriver::$failing = ['push'];

    searchAlertFor($this->me);
    searchAlertFor($this->me);
    expect($subscription->fresh()?->failed_count)->toBe(2);

    // A success in between starts the count again.
    ArrayDriver::$failing = [];
    searchAlertFor($this->me);
    expect($subscription->fresh()?->failed_count)->toBe(0);

    ArrayDriver::$failing = ['push'];
    foreach (range(1, 3) as $_) {
        searchAlertFor($this->me);
    }
    expect(PushSubscription::query()->count())->toBe(0);
});

it('cleans up the subscriptions of signed-out devices every day', function (): void {
    turnPushOn();
    MemberSession::query()->update(['revoked_at' => now()]);

    $this->artisan('notifications:push-clean')->assertSuccessful();

    expect(PushSubscription::query()->count())->toBe(0);
});

it('sends a real push: encrypted for the browser, signed with our key, to its push service', function (): void {
    config(['messaging.channels.push.driver' => 'webpush']);
    Http::fake(['fcm.googleapis.com/*' => Http::response('', 201, ['Location' => 'https://fcm.googleapis.com/0:1733%25abc'])]);
    turnPushOn();

    searchAlertFor($this->me);

    Http::assertSentCount(1);
    Http::assertSent(function (SentRequest $request): bool {
        expect($request->url())->toBe(PUSH_ENDPOINT)
            ->and($request->method())->toBe('POST')
            ->and($request->header('Content-Encoding'))->toBe(['aes128gcm'])
            ->and($request->header('TTL'))->toBe(['86400'])
            ->and(strlen($request->header('Topic')[0]))->toBe(32)
            ->and($request->header('Authorization')[0])->toStartWith('vapid t=')
            ->and($request->header('Authorization')[0])->toEndWith(', k='.WebPushCrypto::base64url(test()->vapid['public']))
            ->and(json_decode(webPushOpened($request->body(), test()->browser, test()->authSecret), true))
            ->toMatchArray(['title' => 'New ads for your saved search', 'url' => '/en/ads/cars?q=axio']);

        return true;
    });
    expect(OutboundMessageLog::query()->where('channel', 'push')->sole()->provider_ref)->toBe('0:1733%25abc');
});

it('removes the subscription when the push service answers 410', function (): void {
    config(['messaging.channels.push.driver' => 'webpush']);
    Http::fake(['fcm.googleapis.com/*' => Http::response('', 410)]);
    turnPushOn();

    searchAlertFor($this->me);

    expect(PushSubscription::query()->count())->toBe(0);
});

it('counts a push service error as a failure, and keeps the subscription for now', function (): void {
    config(['messaging.channels.push.driver' => 'webpush']);
    Http::fake(['fcm.googleapis.com/*' => Http::response('', 500)]);
    $subscription = turnPushOn();

    searchAlertFor($this->me);

    expect($subscription->fresh()?->failed_count)->toBe(1)
        ->and(OutboundMessageLog::query()->where('channel', 'push')->value('failure'))->toBe('provider_error');
});

it('pushes nothing that opens another site', function (string $url): void {
    $subscription = turnPushOn();

    $delivery = app(Notifier::class)->send(new OutboundMessage(Channel::Push, $subscription->public_id, 'notice_push', ['title' => 'Hello', 'text' => 'Hi', 'url' => $url], Locale::English, MessageClass::Transactional, $this->me->id));

    expect($delivery->sent)->toBeFalse()
        ->and($delivery->failure)->toBe('not_our_page')
        ->and(pushesSent())->toBe([]);
})->with(['https://scam.example/pay', '//scam.example/pay', '/\\scam.example/pay', 'javascript:alert(1)', '']);

it('lets a push carry what members wrote, such as an ad title naming a website', function (): void {
    $subscription = turnPushOn();

    $delivery = app(Notifier::class)->send(new OutboundMessage(Channel::Push, $subscription->public_id, 'notice_push', ['title' => 'Your ad is live', 'text' => 'Phones from phones.lk', 'url' => '/en/account/ads'], Locale::English, MessageClass::Transactional, $this->me->id));

    expect($delivery->sent)->toBeTrue();
});

it('sends offers by push only to a member who turned them on (BR10, K-4-14)', function (): void {
    $subscription = turnPushOn();
    $offer = fn () => app(Notifier::class)->send(new OutboundMessage(Channel::Push, $subscription->public_id, 'offer_push', ['title' => 'Offer', 'text' => 'News', 'url' => '/en'], Locale::English, MessageClass::Marketing, $this->me->id));

    expect($offer()->failure)->toBe('no_consent');

    $this->postJson('/api/v1/me/consents/marketing', ['channel' => 'push', 'granted' => true], fromWebsite())->assertOk()
        ->assertJsonPath('data.marketing.push', true);
    expect($offer()->sent)->toBeTrue();
});
