<?php

declare(strict_types=1);

use App\Modules\Identity\Models\User;
use App\Modules\Messaging\Broadcasting\ConversationChanged;
use App\Modules\Messaging\Events\MessageSent;
use App\Modules\Messaging\Models\Conversation;
use App\Modules\Messaging\Models\Message;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;

/**
 * Chat on a weak signal (K-4-02, MSG-01): "Delivered" once a message reaches the other side's app,
 * and a message sent again after a lost answer stored once.
 */
beforeEach(function (): void {
    $this->seller = User::factory()->withPhone('+94771234567')->create(['display_name' => 'Chathura P.']);
    $this->buyer = User::factory()->withPhone('+94770000001')->create(['display_name' => 'Nimal']);
    $this->ad = chatAd($this->seller);
});

function openConversation(string $id): TestResponse
{
    return test()->withHeaders(fromWebsite())->getJson("/api/v1/conversations/{$id}");
}

function sendKeyed(string $conversation, string $body, string $key): TestResponse
{
    return test()->withHeaders(fromWebsite())->postJson("/api/v1/conversations/{$conversation}/messages", ['body' => $body, 'client_key' => $key]);
}

/** @return list<ConversationChanged> */
function deliveredEvents(): array
{
    return Event::dispatched(ConversationChanged::class, static fn (ConversationChanged $event): bool => $event->what === 'delivered')->flatten()->all();
}

it('marks a message delivered when the other side\'s app has it, and tells the sender only, once', function (): void {
    Event::fake([ConversationChanged::class]);
    actAs('+94770000001');
    $id = startChat($this->ad, 'Is it still available?')->json('data.id');

    // The sender's own app does not deliver their message.
    openConversation($id)->assertOk()->assertJsonPath('data.messages.0.delivered_at', null);
    chatInbox()->assertOk();
    expect(deliveredEvents())->toBe([]);

    // The seller's inbox has it: delivered, not read.
    actAs('+94771234567');
    chatInbox()->assertOk();
    chatInbox()->assertOk();

    $events = deliveredEvents();
    expect($events)->toHaveCount(1)
        ->and($events[0]->conversationId)->toBe($id)
        ->and(array_map(static fn (PrivateChannel $c): string => $c->name, $events[0]->broadcastOn()))->toBe(['private-chat.'.$this->buyer->public_id]);

    actAs('+94770000001');
    openConversation($id)->assertOk()
        ->assertJsonPath('data.messages.0.read_at', null)
        ->assertJsonPath('data.messages.0.delivered_at', fn (?string $at): bool => $at !== null);
});

it('delivers on opening the conversation, and reading delivers too', function (): void {
    actAs('+94770000001');
    $id = startChat($this->ad, 'Is it still available?')->json('data.id');
    $other = startChat(chatAd($this->seller), 'And this one?')->json('data.id');

    actAs('+94771234567');
    openConversation($id)->assertOk();
    test()->withHeaders(fromWebsite())->postJson("/api/v1/conversations/{$other}/read")->assertNoContent();

    $messageOf = static fn (string $conversation): Message => Message::query()
        ->where('conversation_id', Conversation::query()->where('public_id', $conversation)->value('id'))->sole();
    expect($messageOf($id)->delivered_at)->not->toBeNull()->and($messageOf($id)->read_at)->toBeNull()
        ->and($messageOf($other)->delivered_at)->not->toBeNull()->and($messageOf($other)->read_at)->not->toBeNull();
});

it('stores a message once when the device sends it again with the same key', function (): void {
    Event::fake([MessageSent::class, ConversationChanged::class]);
    actAs('+94770000001');

    $started = test()->withHeaders(fromWebsite())->postJson('/api/v1/conversations', ['ad' => $this->ad->public_id, 'body' => 'Is it still available?', 'client_key' => 'k-first-0000000001']);
    $id = $started->assertCreated()->json('data.id');
    test()->withHeaders(fromWebsite())->postJson('/api/v1/conversations', ['ad' => $this->ad->public_id, 'body' => 'Is it still available?', 'client_key' => 'k-first-0000000001'])
        ->assertCreated()->assertJsonPath('data.id', $id);

    $sent = sendKeyed($id, 'Can I see it on Saturday?', 'k-second-000000001')->assertCreated();
    // Sent again after a lost answer: the message stored the first time, even with other words.
    sendKeyed($id, 'Can I see it on Saturday?', 'k-second-000000001')->assertOk()->assertJsonPath('data.id', $sent->json('data.id'));
    sendKeyed($id, 'Typed again', 'k-second-000000001')->assertOk()->assertJsonPath('data.body', 'Can I see it on Saturday?');

    expect(Message::query()->pluck('body')->all())->toBe(['Is it still available?', 'Can I see it on Saturday?'])
        ->and(Conversation::query()->sole()->seller_unread)->toBe(2);
    Event::assertDispatchedTimes(MessageSent::class, 2);
    Event::assertDispatchedTimes(ConversationChanged::class, 2);

    // A key is the sender's own: the other side's message with the same key is another message.
    actAs('+94771234567');
    sendKeyed($id, 'Yes, Saturday is fine.', 'k-second-000000001')->assertCreated();
    expect(Message::query()->count())->toBe(3);

    // Only the sender sees their keys.
    openConversation($id)->assertOk()
        ->assertJsonPath('data.messages.0.client_key', null)
        ->assertJsonPath('data.messages.2.client_key', 'k-second-000000001');
    actAs('+94770000001');
    openConversation($id)->assertOk()
        ->assertJsonPath('data.messages.0.client_key', 'k-first-0000000001')
        ->assertJsonPath('data.messages.2.client_key', null);
});

it('answers a message sent again without counting it, even past the limit', function (): void {
    actAs('+94770000001');
    $id = startChat($this->ad, 'Is it still available?')->json('data.id');
    config(['limits.limits.chat_messages' => [['max' => 1, 'per' => 60, 'by' => 'user']]]);

    sendKeyed($id, 'Saturday?', 'k-limit-0000000001')->assertCreated();
    sendKeyed($id, 'Saturday?', 'k-limit-0000000001')->assertOk();
    sendKeyed($id, 'Sunday?', 'k-limit-0000000002')->assertStatus(429);
});

it('refuses a key that is not one', function (): void {
    actAs('+94770000001');
    $id = startChat($this->ad, 'Is it still available?')->json('data.id');

    sendKeyed($id, 'Hello', 'short')->assertStatus(422)->assertJsonPath('error.fields.client_key.0', fn (string $m): bool => $m !== '');
    sendKeyed($id, 'Hello', str_repeat('a', 65))->assertStatus(422);
    sendKeyed($id, 'Hello', 'has spaces in it ok?')->assertStatus(422);
    // Without a key, as before: each send is a message.
    chatSend($id, 'Hello')->assertCreated();
    chatSend($id, 'Hello')->assertCreated();
});
