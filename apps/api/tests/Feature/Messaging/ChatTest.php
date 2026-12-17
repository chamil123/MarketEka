<?php

declare(strict_types=1);

use App\Modules\Identity\Models\User;
use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Messaging\Models\Conversation;
use App\Modules\Messaging\Models\Message;

/**
 * Chat (K-4-01, MSG-01): a buyer writes to the seller of a live ad, one conversation per ad and
 * buyer; both sides read it in their inbox, write back and mark it read.
 */
const SELLER_PHONE = '+94771234567';
const BUYER_PHONE = '+94770000001';

beforeEach(function (): void {
    $this->seller = User::factory()->withPhone(SELLER_PHONE)->create(['display_name' => 'Chathura P.']);
    $this->ad = chatAd($this->seller);
});

it('lets a buyer write to the seller of a live ad, and continues the same conversation', function (): void {
    actAs(BUYER_PHONE);

    $id = startChat($this->ad, "  Is it still available?  \n  ")->assertCreated()->json('data.id');
    expect(startChat($this->ad, 'ඔබ කොහේද?')->assertCreated()->json('data.id'))->toBe($id);

    $conversation = Conversation::query()->sole();
    expect($conversation->public_id)->toBe($id)
        ->and($conversation->seller_id)->toBe($this->seller->id)
        ->and($conversation->seller_unread)->toBe(2)
        ->and($conversation->buyer_unread)->toBe(0)
        ->and(Message::query()->orderBy('id')->get()->map->only(['body', 'text_script'])->all())->toBe([
            ['body' => 'Is it still available?', 'text_script' => 'latn'],
            ['body' => 'ඔබ කොහේද?', 'text_script' => 'sinh'],
        ]);
});

it('refuses the seller\'s own ad, an ad not live, and a message that is empty or too long', function (): void {
    actAs(SELLER_PHONE);
    startChat($this->ad, 'Hello')->assertUnprocessable()->assertJsonPath('error.code', 'own_ad');

    actAs(BUYER_PHONE);
    startChat(chatAd($this->seller, ['status' => ListingStatus::Paused]), 'Hello')->assertNotFound();
    // Spaces alone are refused, by the request's own check or the chat's.
    startChat($this->ad, " \u{200B} ")->assertUnprocessable()->assertJsonStructure(['error' => ['fields' => ['body']]]);
    config(['chat.message_max' => 10]);
    startChat($this->ad, 'ලස්සන වාහනයක් නේද මේ?')->assertUnprocessable()->assertJsonPath('error.code', 'message_too_long')->assertJsonPath('error.fields.body.0', 'A message can be at most 10 letters long.');
    expect(Conversation::query()->count())->toBe(0);
});

it('shows each side its inbox: buying or selling, the other person, the ad, the last message, the unread', function (): void {
    actAs(BUYER_PHONE);
    $id = startChat($this->ad, 'Is it still available?')->json('data.id');

    $mine = chatInbox()->assertOk()->json();
    expect($mine['meta'])->toBe(['page' => 1, 'last_page' => 1, 'unread' => 0])
        ->and($mine['data'][0])->toMatchArray([
            'id' => $id, 'role' => 'buying', 'status' => 'open', 'unread' => 0,
            'last_message' => ['kind' => 'text', 'body' => 'Is it still available?', 'text_lang' => 'en', 'from_me' => true, 'sent_at' => $mine['data'][0]['last_message']['sent_at']],
        ])
        ->and($mine['data'][0]['other'])->toMatchArray(['id' => $this->seller->public_id, 'name' => 'Chathura P.', 'kind' => 'private', 'phone_verified' => true, 'reachable' => true])
        ->and($mine['data'][0]['ad'])->toMatchArray(['id' => $this->ad->public_id, 'title' => 'Toyota Axio 2017', 'shown' => true, 'available' => true]);
    expect(chatInbox('?box=selling')->json('data'))->toBe([]);

    actAs(SELLER_PHONE);
    $theirs = chatInbox()->json();
    expect($theirs['meta']['unread'])->toBe(1)
        ->and($theirs['data'][0])->toMatchArray(['id' => $id, 'role' => 'selling', 'unread' => 1])
        ->and($theirs['data'][0]['last_message']['from_me'])->toBeFalse()
        ->and(chatInbox('?box=unread')->json('data.*.id'))->toBe([$id])
        ->and(chatInbox('?box=buying')->json('data'))->toBe([]);
});

it('writes back, marks the other side\'s messages read, and pages through a conversation', function (): void {
    actAs(BUYER_PHONE);
    $id = startChat($this->ad, 'Is it still available?')->json('data.id');

    actAs(SELLER_PHONE);
    $reply = chatSend($id, 'Yes. You can see it this weekend.')->assertCreated()->json('data');
    expect($reply)->toMatchArray(['from_me' => true, 'kind' => 'text', 'body' => 'Yes. You can see it this weekend.', 'read_at' => null]);
    test()->withHeaders(fromWebsite())->postJson("/api/v1/conversations/{$id}/read")->assertNoContent();
    expect(Conversation::query()->sole()->seller_unread)->toBe(0)
        ->and(Message::query()->orderBy('id')->first()?->read_at)->not->toBeNull();

    actAs(BUYER_PHONE);
    $view = test()->withHeaders(fromWebsite())->getJson("/api/v1/conversations/{$id}")->assertOk()->json('data');
    expect($view)->toMatchArray(['id' => $id, 'role' => 'buying', 'unread' => 1, 'has_more' => false])
        ->and(array_column($view['messages'], 'body'))->toBe(['Is it still available?', 'Yes. You can see it this weekend.'])
        ->and($view['messages'][0]['read_at'])->not->toBeNull()
        ->and($view['messages'][1]['from_me'])->toBeFalse();

    // Pages: the latest first, older before them, newer since one.
    config(['chat.messages_per_page' => 2]);
    chatSend($id, 'Saturday at 10?')->assertCreated();
    $latest = test()->withHeaders(fromWebsite())->getJson("/api/v1/conversations/{$id}")->json('data');
    expect(array_column($latest['messages'], 'body'))->toBe(['Yes. You can see it this weekend.', 'Saturday at 10?'])
        ->and($latest['has_more'])->toBeTrue();
    $older = test()->withHeaders(fromWebsite())->getJson("/api/v1/conversations/{$id}?before={$latest['messages'][0]['id']}")->json('data');
    expect(array_column($older['messages'], 'body'))->toBe(['Is it still available?'])
        ->and($older['has_more'])->toBeFalse();
    $newer = test()->withHeaders(fromWebsite())->getJson("/api/v1/conversations/{$id}?after={$view['messages'][0]['id']}")->json('data');
    expect(array_column($newer['messages'], 'body'))->toBe(['Yes. You can see it this weekend.', 'Saturday at 10?']);
});

it('keeps a conversation to its two members', function (): void {
    actAs(BUYER_PHONE);
    $id = startChat($this->ad, 'Is it still available?')->json('data.id');

    actAs('+94770000002');
    test()->withHeaders(fromWebsite())->getJson("/api/v1/conversations/{$id}")->assertNotFound();
    chatSend($id, 'Me too')->assertNotFound();
    expect(chatInbox()->json('data'))->toBe([]);
});

it('goes on after the ad is sold, but not with a member who can no longer be reached', function (): void {
    actAs(BUYER_PHONE);
    $id = startChat($this->ad, 'Is it still available?')->json('data.id');
    $this->ad->update(['status' => ListingStatus::Sold, 'sold_at' => now()]);

    chatSend($id, 'Oh, sold already?')->assertCreated();
    expect(chatInbox()->json('data.0.ad'))->toMatchArray(['shown' => true, 'available' => false]);

    $this->seller->update(['status' => 'suspended']);
    chatSend($id, 'Hello?')->assertStatus(409)->assertJsonPath('error.code', 'member_unavailable');
    expect(chatInbox()->json('data.0.other.reachable'))->toBeFalse();
});

it('is for signed-in members, while chat is on, within the limits', function (): void {
    test()->withHeaders(fromWebsite())->postJson('/api/v1/conversations', ['ad' => $this->ad->public_id, 'body' => 'Hi'])->assertUnauthorized();

    actAs(BUYER_PHONE);
    config(['features.chat.default' => false]);
    startChat($this->ad, 'Hi')->assertStatus(503)->assertJsonPath('error.code', 'feature_off');
    config(['features.chat.default' => true]);

    // A new conversation counts against first_messages (first_messages_new: this account is new);
    // a message in one already started, chat_messages.
    config(['limits.limits.first_messages_new' => [['max' => 1, 'per' => 86_400, 'by' => 'user']], 'limits.limits.chat_messages' => [['max' => 2, 'per' => 60, 'by' => 'user']]]);
    startChat($this->ad, 'Hi')->assertCreated();
    startChat(chatAd($this->seller), 'Hi again')->assertStatus(429)->assertJsonPath('error.code', 'too_many_requests');
    $id = Conversation::query()->sole()->public_id;
    chatSend($id, 'One')->assertCreated();
    chatSend($id, 'Two')->assertCreated();
    chatSend($id, 'Three')->assertStatus(429);
});

it('lets a new account start fewer conversations than an older one (K-4-07)', function (): void {
    config([
        'limits.limits.first_messages_new' => [['max' => 1, 'per' => 3600, 'by' => 'user']],
        'limits.limits.first_messages' => [['max' => 2, 'per' => 86_400, 'by' => 'user']],
    ]);
    actAs(BUYER_PHONE);
    startChat($this->ad, 'Hi')->assertCreated();
    startChat(chatAd($this->seller), 'Hi again')->assertStatus(429)
        ->assertJsonPath('error.message', 'New accounts can start only a few conversations at a time. Continue the ones you have started. Try again in one hour.');

    // Once the account is older than chat.new_member_days, the wider limit applies.
    User::query()->where('id', '!=', $this->seller->id)->update(['created_at' => now()->subDays(15)]);
    startChat(chatAd($this->seller), 'Hi again')->assertCreated();
    startChat(chatAd($this->seller), 'And this one?')->assertCreated();
    startChat(chatAd($this->seller), 'One more')->assertStatus(429)->assertJsonPath('error.message', fn (string $m): bool => str_starts_with($m, 'You have started many conversations today.'));
});
