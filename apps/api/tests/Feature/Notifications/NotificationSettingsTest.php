<?php

declare(strict_types=1);

use App\Modules\Identity\Models\User;
use App\Modules\Notifications\Actions\Inbox;
use App\Modules\Notifications\Actions\NotificationPreferences;
use App\Modules\Notifications\Channels\ArrayDriver;
use App\Modules\Notifications\Channels\WebPushCrypto;
use App\Modules\Notifications\Contracts\NoticeType;
use App\Modules\Notifications\Models\MemberNotification;

/*
 * Notification settings (K-4-14, NTF-06; 09 §5.7): email and push per kind of notice, quiet hours,
 * and what they change when a member is told something. The centre always has every notice, and
 * notices about the account always come.
 */

const SETTINGS = '/api/v1/me/notification-settings';

beforeEach(function (): void {
    // A device stays signed in for the session's lifetime (30 days, .env.example), and these
    // tests move the clock by hours: a local .env may keep sessions shorter.
    config(['session.lifetime' => 43_200]);
    actAs('+94770000001');
    $this->me = User::query()->orderByDesc('id')->firstOrFail();
    $this->me->forceFill(['email' => 'kasun@example.com', 'email_verified_at' => now()])->save();

    // A device with alerts on.
    $vapid = WebPushCrypto::newKeyPair();
    config([
        'messaging.push.public_key' => WebPushCrypto::base64url($vapid['public']),
        'messaging.push.private_key' => WebPushCrypto::base64url($vapid['private']),
    ]);
    $browser = WebPushCrypto::newKeyPair();
    $this->putJson('/api/v1/me/push', ['endpoint' => 'https://fcm.googleapis.com/fcm/send/settings', 'keys' => [
        'p256dh' => WebPushCrypto::base64url($browser['public']),
        'auth' => WebPushCrypto::base64url(random_bytes(16)),
    ]])->assertOk();
    // Midday in Sri Lanka, outside quiet hours.
    $this->travelTo(now()->setTimezone('Asia/Colombo')->setTime(12, 0)->utc());
});

/** @return array<string, int> how many messages went by each channel */
function toldBy(): array
{
    return array_count_values(array_column(ArrayDriver::$sent, 'channel'));
}

function tell(User $member, NoticeType $type): void
{
    ArrayDriver::reset();
    $data = match ($type) {
        NoticeType::SearchAlert => ['search' => 1, 'title' => '“axio”', 'count' => 1, 'path' => '/ads?q=axio'],
        NoticeType::PriceDropped => ['listing' => '01JLISTING000000000000000', 'title' => 'Toyota Axio', 'amount' => 450_000_000, 'was' => 485_000_000, 'currency' => 'LKR'],
        NoticeType::MessageReceived => ['conversation' => '01JCONVERSATION0000000000', 'name' => 'Nimal', 'title' => 'Toyota Axio'],
        NoticeType::AccountWarned => ['code' => 'C1'],
        default => ['listing' => '01JLISTING000000000000000', 'title' => 'Toyota Axio'],
    };
    app(Inbox::class)->notify($member->id, $type, $data);
}

it('starts with everything on, account notices fixed, and quiet hours on', function (): void {
    $this->getJson(SETTINGS)->assertOk()->assertExactJson(['data' => [
        'kinds' => [
            ['kind' => 'ads', 'email' => true, 'push' => true, 'fixed' => false],
            ['kind' => 'messages', 'email' => true, 'push' => true, 'fixed' => false],
            ['kind' => 'alerts', 'email' => true, 'push' => true, 'fixed' => false],
            ['kind' => 'account', 'email' => true, 'push' => true, 'fixed' => true],
        ],
        'email' => true,
        'quiet_hours' => ['on' => true, 'from' => '22:00', 'to' => '07:00'],
    ]]);
});

it('is for signed-in members only', function (): void {
    $this->flushSession();
    app('auth')->forgetGuards();

    $this->getJson(SETTINGS)->assertUnauthorized();
    $this->patchJson(SETTINGS, ['kind' => 'ads', 'channel' => 'email', 'enabled' => false], fromWebsite())->assertUnauthorized();
});

it('changes one switch at a time, and keeps it', function (): void {
    $this->patchJson(SETTINGS, ['kind' => 'messages', 'channel' => 'email', 'enabled' => false], fromWebsite())->assertOk()
        ->assertJsonPath('data.kinds.1', ['kind' => 'messages', 'email' => false, 'push' => true, 'fixed' => false]);
    $this->patchJson(SETTINGS, ['kind' => 'messages', 'channel' => 'push', 'enabled' => false], fromWebsite())->assertOk();
    $this->patchJson(SETTINGS, ['kind' => 'messages', 'channel' => 'email', 'enabled' => true], fromWebsite())->assertOk();
    $this->patchJson(SETTINGS, ['quiet_hours' => false], fromWebsite())->assertOk()->assertJsonPath('data.quiet_hours.on', false);

    $this->getJson(SETTINGS)
        ->assertJsonPath('data.kinds.1', ['kind' => 'messages', 'email' => true, 'push' => false, 'fixed' => false])
        ->assertJsonPath('data.kinds.0.push', true);
    expect(app(NotificationPreferences::class)->of($this->me->id)['quiet_hours'])->toBeFalse();
});

it('does not let a member turn off what is not a choice', function (array $body): void {
    $this->patchJson(SETTINGS, $body, fromWebsite())->assertStatus(422)->assertJsonPath('error.code', 'validation_failed');
})->with([
    'account notices' => [['kind' => 'account', 'channel' => 'email', 'enabled' => false]],
    'SMS' => [['kind' => 'ads', 'channel' => 'sms', 'enabled' => false]],
    'the notification centre' => [['kind' => 'ads', 'channel' => 'in_app', 'enabled' => false]],
    'a kind without its channel' => [['kind' => 'ads', 'enabled' => false]],
    'a switch without its kind' => [['channel' => 'email', 'enabled' => false]],
]);

it('tells a member by email and push only for the kinds they keep them on for', function (): void {
    tell($this->me, NoticeType::SearchAlert);
    expect(toldBy())->toBe(['email' => 1, 'push' => 1]);

    $this->patchJson(SETTINGS, ['kind' => 'alerts', 'channel' => 'email', 'enabled' => false], fromWebsite())->assertOk();
    tell($this->me, NoticeType::SearchAlert);
    expect(toldBy())->toBe(['push' => 1]);

    $this->patchJson(SETTINGS, ['kind' => 'alerts', 'channel' => 'push', 'enabled' => false], fromWebsite())->assertOk();
    tell($this->me, NoticeType::SearchAlert);
    expect(toldBy())->toBe([]);

    // Other kinds are not touched, and the centre keeps every notice.
    tell($this->me, NoticeType::AdLive);
    expect(toldBy())->toBe(['email' => 1, 'push' => 1])
        ->and(MemberNotification::query()->where('user_id', $this->me->id)->count())->toBe(4);
});

it('always tells a member about their account', function (): void {
    foreach (['ads', 'messages', 'alerts'] as $kind) {
        foreach (['email', 'push'] as $channel) {
            $this->patchJson(SETTINGS, ['kind' => $kind, 'channel' => $channel, 'enabled' => false], fromWebsite())->assertOk();
        }
    }

    tell($this->me, NoticeType::MessageReceived);
    expect(toldBy())->toBe([]);

    tell($this->me, NoticeType::AccountWarned);
    expect(toldBy())->toBe(['email' => 1, 'push' => 1]);
});

it('pushes without sound or vibration in quiet hours, unless the member turned them off', function (): void {
    $silent = function (): bool {
        $push = collect(ArrayDriver::$sent)->firstWhere('channel', 'push');

        return (bool) json_decode((string) ($push['text'] ?? '{}'), true)['silent'];
    };

    $this->travelTo(now()->setTimezone('Asia/Colombo')->setTime(23, 30)->utc());
    tell($this->me, NoticeType::MessageReceived);
    expect($silent())->toBeTrue();

    $this->travelTo(now()->setTimezone('Asia/Colombo')->addDay()->setTime(6, 59)->utc());
    tell($this->me, NoticeType::MessageReceived);
    expect($silent())->toBeTrue();

    $this->travelTo(now()->setTimezone('Asia/Colombo')->setTime(7, 0)->utc());
    tell($this->me, NoticeType::MessageReceived);
    expect($silent())->toBeFalse();

    $this->travelTo(now()->setTimezone('Asia/Colombo')->setTime(23, 30)->utc());
    $this->patchJson(SETTINGS, ['quiet_hours' => false], fromWebsite())->assertOk();
    tell($this->me, NoticeType::MessageReceived);
    expect($silent())->toBeFalse();
});

it('keeps one member\'s settings from another', function (): void {
    $this->patchJson(SETTINGS, ['kind' => 'ads', 'channel' => 'push', 'enabled' => false], fromWebsite())->assertOk();
    actAs('+94770000002');

    $this->getJson(SETTINGS)->assertJsonPath('data.kinds.0.push', true)->assertJsonPath('data.email', false);
});

it('offers push in the member\'s marketing choices, off until turned on', function (): void {
    $this->getJson('/api/v1/me/consents')->assertOk()->assertJsonPath('data.marketing.push', false);
    $this->postJson('/api/v1/me/consents/marketing', ['channel' => 'push', 'granted' => true], fromWebsite())->assertOk()
        ->assertJsonPath('data.marketing', ['whatsapp' => false, 'sms' => false, 'email' => false, 'push' => true]);
});
