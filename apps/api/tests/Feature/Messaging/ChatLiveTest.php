<?php

declare(strict_types=1);

use App\Modules\Identity\Models\User;
use App\Modules\Messaging\Broadcasting\ChatChannel;
use App\Modules\Messaging\Broadcasting\ConversationChanged;
use App\Modules\Messaging\Events\ConversationRead;
use App\Modules\Messaging\Events\MessageSent;
use App\Modules\Messaging\Models\Message;
use App\Modules\Notifications\Listeners\TellMemberOfUnreadMessage;
use App\Modules\Notifications\Models\MemberNotification;
use App\Shared\Features\Features;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Events\CallQueuedListener;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;

/**
 * Chat, second part (K-4-01): live delivery on each member's private channel (Reverb), the
 * navigation's unread counts, and a notice to a member who has not read a message.
 */
beforeEach(function (): void {
    $this->seller = User::factory()->withPhone('+94771234567')->create(['display_name' => 'Chathura P.']);
    $this->buyer = User::factory()->withPhone('+94770000001')->create(['display_name' => 'Nimal']);
    $this->ad = chatAd($this->seller);
});

/** Live delivery on, as with BROADCAST_CONNECTION=reverb; tests run with no broadcaster. */
function liveDeliveryOn(): void
{
    config([
        'broadcasting.default' => 'reverb',
        'broadcasting.connections.reverb.key' => 'test-key',
        'broadcasting.connections.reverb.secret' => 'test-secret',
        'broadcasting.connections.reverb.app_id' => '1',
        'broadcasting.connections.reverb.options.host' => '127.0.0.1',
        'chat.live' => ['host' => 'ws.marketeka.test', 'port' => 443, 'scheme' => 'https'],
    ]);
    // MessagingServiceProvider registered the channel on the broadcaster it booted with.
    Broadcast::channel(ChatChannel::PATTERN, ChatChannel::class);
}

/** @return list<string> */
function channelsOf(ConversationChanged $event): array
{
    return array_map(static fn (PrivateChannel $channel): string => $channel->name, $event->broadcastOn());
}

function joinChannel(string $channel, string $socket = '123.456'): TestResponse
{
    return test()->withHeaders(fromWebsite())->postJson('/api/v1/broadcasting/auth', ['socket_id' => $socket, 'channel_name' => $channel]);
}

it('tells both sides on their private channels when a message comes, and never what it says', function (): void {
    Event::fake([ConversationChanged::class]);
    actAs('+94770000001');

    $id = startChat($this->ad, 'Is it still available?')->assertCreated()->json('data.id');

    Event::assertDispatched(ConversationChanged::class, fn (ConversationChanged $event): bool => $event->conversationId === $id
        && $event->what === 'message'
        && channelsOf($event) === ['private-chat.'.$this->buyer->public_id, 'private-chat.'.$this->seller->public_id]
        && $event->broadcastAs() === 'conversation.changed'
        && $event->broadcastWith() === ['conversation' => $id, 'what' => 'message']);
});

it('tells both sides when one reads the other\'s messages, once', function (): void {
    Event::fake([ConversationChanged::class, ConversationRead::class]);
    actAs('+94770000001');
    $id = startChat($this->ad, 'Is it still available?')->json('data.id');

    actAs('+94771234567');
    test()->withHeaders(fromWebsite())->postJson("/api/v1/conversations/{$id}/read")->assertNoContent();
    test()->withHeaders(fromWebsite())->postJson("/api/v1/conversations/{$id}/read")->assertNoContent();

    Event::assertDispatchedTimes(ConversationRead::class, 1);
    Event::assertDispatched(ConversationRead::class, fn (ConversationRead $event): bool => $event->conversationId === $id && $event->memberId === $this->seller->id);
    Event::assertDispatched(ConversationChanged::class, fn (ConversationChanged $event): bool => $event->what === 'read'
        && channelsOf($event) === ['private-chat.'.$this->seller->public_id, 'private-chat.'.$this->buyer->public_id]);
});

it('says where to connect, or nothing while live delivery is off', function (): void {
    test()->withHeaders(fromWebsite())->getJson('/api/v1/me/chat/live')->assertUnauthorized();
    actAs('+94770000001');

    test()->withHeaders(fromWebsite())->getJson('/api/v1/me/chat/live')->assertOk()->assertExactJson(['data' => null]);

    liveDeliveryOn();
    test()->withHeaders(fromWebsite())->getJson('/api/v1/me/chat/live')->assertOk()->assertExactJson(['data' => [
        'key' => 'test-key', 'host' => 'ws.marketeka.test', 'port' => 443, 'scheme' => 'https', 'channel' => 'chat.'.$this->buyer->public_id,
    ]]);
});

it('lets a member join their own channel and no other', function (): void {
    actAs('+94770000001');
    $mine = 'private-chat.'.$this->buyer->public_id;
    joinChannel($mine)->assertNotFound();

    liveDeliveryOn();
    expect(joinChannel($mine)->assertOk()->json('auth'))->toBe('test-key:'.hash_hmac('sha256', '123.456:'.$mine, 'test-secret'));
    joinChannel('private-chat.'.$this->seller->public_id)->assertForbidden()->assertJsonPath('error.code', 'forbidden');
    joinChannel('presence-chat.'.$this->buyer->public_id)->assertUnprocessable();
    joinChannel('chat.'.$this->buyer->public_id)->assertUnprocessable();
    joinChannel($mine, 'not-a-socket')->assertUnprocessable();
});

it('counts unread notifications and messages for the navigation in one request', function (): void {
    actAs('+94770000001');
    $id = startChat($this->ad, 'Is it still available?')->json('data.id');
    chatSend($id, 'And the price?')->assertCreated();

    actAs('+94771234567');
    // The notice of the first message: tests run the queue at once, without its delay.
    test()->withHeaders(fromWebsite())->getJson('/api/v1/me/unread')->assertOk()->assertExactJson(['data' => ['notifications' => 1, 'messages' => 2]]);

    test()->withHeaders(fromWebsite())->postJson("/api/v1/conversations/{$id}/read")->assertNoContent();
    test()->withHeaders(fromWebsite())->getJson('/api/v1/me/unread')->assertExactJson(['data' => ['notifications' => 0, 'messages' => 0]]);

    app(Features::class)->set('chat', false, 1, 'Test');
    test()->withHeaders(fromWebsite())->getJson('/api/v1/me/unread')->assertExactJson(['data' => ['notifications' => 0, 'messages' => 0]]);
});

it('tells a member who has not read a message after some minutes: once per conversation, without its text', function (): void {
    Queue::fake();
    actAs('+94770000001');
    $id = startChat($this->ad, 'Pay the advance at https://pay.example/x')->json('data.id');
    // Queued for 5 minutes later (the fake queue keeps the job, not its delay).
    Queue::assertPushed(CallQueuedListener::class, fn (CallQueuedListener $job): bool => $job->class === TellMemberOfUnreadMessage::class);
    expect(app(TellMemberOfUnreadMessage::class)->withDelay(new MessageSent($id, '', 0, 0)))->toBe(300);

    $tell = function (): void {
        $message = Message::query()->latest('id')->firstOrFail();
        app(TellMemberOfUnreadMessage::class)->handle(new MessageSent('', $message->public_id, $message->sender_id, $this->seller->id));
    };
    $tell();
    chatSend($id, 'Hello?')->assertCreated();
    $tell();
    expect(MemberNotification::query()->where('user_id', $this->seller->id)->count())->toBe(1);

    actAs('+94771234567');
    $notice = test()->withHeaders(fromWebsite())->getJson('/api/v1/me/notifications?group=messages')->assertOk()->json('data.0');
    expect($notice)->toMatchArray([
        'type' => 'message_received', 'group' => 'messages', 'read' => false, 'path' => "/messages/{$id}",
        'title' => 'New message from Nimal',
        'text' => 'About “Toyota Axio 2017”. Open the conversation in Marketeka to read it and reply.',
    ])->and(json_encode($notice))->not->toContain('pay.example');
    expect(test()->withHeaders(fromWebsite(['X-Locale' => 'si']))->getJson('/api/v1/me/notifications')->json('data.0.title'))->toBe('Nimal ගෙන් නව පණිවිඩයක්');

    // Opening the conversation reads its notice; a message read in time is not told.
    test()->withHeaders(fromWebsite())->postJson("/api/v1/conversations/{$id}/read")->assertNoContent();
    expect(MemberNotification::query()->sole()->read_at)->not->toBeNull();
    $tell();
    expect(MemberNotification::query()->count())->toBe(1);

    // A new unread message is told again.
    actAs('+94770000001');
    chatSend($id, 'Still there?')->assertCreated();
    $tell();
    expect(MemberNotification::query()->whereNull('read_at')->count())->toBe(1);
});

it('names a sender who gave no name as a member, in the member\'s language', function (): void {
    $this->buyer->forceFill(['display_name' => null])->save();
    actAs('+94770000001');
    startChat($this->ad, 'Is it still available?');

    actAs('+94771234567');
    expect(test()->withHeaders(fromWebsite(['X-Locale' => 'ta']))->getJson('/api/v1/me/notifications')->json('data.0.title'))->toBe('Marketeka உறுப்பினர் இடமிருந்து புதிய செய்தி');
});
