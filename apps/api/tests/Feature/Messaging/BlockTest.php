<?php

declare(strict_types=1);

use App\Modules\Identity\Models\User;
use App\Modules\Messaging\Broadcasting\ConversationChanged;
use App\Modules\Messaging\Models\Conversation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;

/**
 * Blocking from chat (K-4-07, MSG-07, 09 §5.6): a block is between two members. While either has
 * blocked the other, neither writes to the other and no new conversation starts; the one blocked
 * is only told the member cannot be reached. Unblocking opens their conversations again, unless
 * the other blocked too.
 */
beforeEach(function (): void {
    $this->seller = User::factory()->withPhone('+94771234567')->create(['display_name' => 'Chathura P.']);
    $this->ad = chatAd($this->seller);
    $this->otherAd = chatAd($this->seller, ['title' => 'Honda Fit 2014']);
});

function blockIn(string $conversation): TestResponse
{
    return test()->withHeaders(fromWebsite())->postJson("/api/v1/conversations/{$conversation}/block");
}

function unblockIn(string $conversation): TestResponse
{
    return test()->withHeaders(fromWebsite())->deleteJson("/api/v1/conversations/{$conversation}/block");
}

function viewChat(string $conversation): TestResponse
{
    return test()->withHeaders(fromWebsite())->getJson("/api/v1/conversations/{$conversation}");
}

it('stops both sides writing, in every conversation between them, and tells the one blocked only that the member cannot be reached', function (): void {
    actAs('+94770000001');
    $id = startChat($this->ad, 'Is it still available?')->json('data.id');
    $second = startChat($this->otherAd, 'And the Fit?')->json('data.id');

    Event::fake([ConversationChanged::class]);
    actAs('+94771234567');
    blockIn($id)->assertNoContent();
    blockIn($id)->assertNoContent();
    expect(DB::table('user_blocks')->count())->toBe(1)
        ->and(Conversation::query()->pluck('status')->unique()->all())->toBe(['blocked']);
    Event::assertDispatched(ConversationChanged::class, static fn (ConversationChanged $e): bool => $e->what === 'status' && $e->conversationId === $second && count($e->memberIds) === 2);

    // The one who blocked: they see it, may unblock, and may not write until they do.
    viewChat($id)->assertOk()->assertJsonPath('data.status', 'blocked')->assertJsonPath('data.blocked_by_me', true)->assertJsonCount(1, 'data.messages');
    chatSend($id, 'Sold, sorry')->assertStatus(409)->assertJsonPath('error.code', 'blocked_by_you')
        ->assertJsonPath('error.message', 'You blocked this member. Unblock them to write again.');

    // The one blocked: the conversation stays theirs to read, but the member cannot be reached.
    actAs('+94770000001');
    viewChat($id)->assertOk()->assertJsonPath('data.status', 'blocked')->assertJsonPath('data.blocked_by_me', false);
    chatInbox()->assertJsonPath('data.0.status', 'blocked')->assertJsonPath('data.0.blocked_by_me', false);
    chatSend($second, 'Hello?')->assertStatus(409)->assertJsonPath('error.code', 'member_unavailable');
    startChat($this->ad, 'Hello again?')->assertStatus(409)->assertJsonPath('error.code', 'member_unavailable');
    startChat(chatAd($this->seller, ['title' => 'Toyota Aqua 2015']), 'Is this one available?')->assertStatus(409)->assertJsonPath('error.code', 'member_unavailable');
    expect(Conversation::query()->count())->toBe(2);
});

it('opens the conversations again when unblocked, unless the other side blocked too', function (): void {
    actAs('+94770000001');
    $id = startChat($this->ad, 'Is it still available?')->json('data.id');
    blockIn($id)->assertNoContent();

    actAs('+94771234567');
    blockIn($id)->assertNoContent();
    unblockIn($id)->assertNoContent();
    // The buyer's block still stands.
    viewChat($id)->assertJsonPath('data.status', 'blocked')->assertJsonPath('data.blocked_by_me', false);
    chatSend($id, 'Hello?')->assertStatus(409)->assertJsonPath('error.code', 'member_unavailable');

    actAs('+94770000001');
    unblockIn($id)->assertNoContent();
    viewChat($id)->assertJsonPath('data.status', 'open')->assertJsonPath('data.blocked_by_me', false);
    chatSend($id, 'Sorry, is it still available?')->assertCreated();
    expect(DB::table('user_blocks')->count())->toBe(0);
});

it('blocks only from a conversation of the member, and leaves other members alone', function (): void {
    blockIn('01M8FZX2RVG0TVW4JPENH73C27')->assertUnauthorized();

    actAs('+94770000001');
    $id = startChat($this->ad, 'Is it still available?')->json('data.id');

    actAs('+94770000002');
    blockIn($id)->assertNotFound();
    $theirs = startChat($this->ad, 'Hello, is this still available?')->assertCreated()->json('data.id');

    actAs('+94771234567');
    blockIn($id)->assertNoContent();
    chatSend($theirs, 'Yes, it is.')->assertCreated();
});

it('lists the members a member blocked, and unblocks one from the list', function (): void {
    actAs('+94770000001');
    $id = startChat($this->ad, 'Is it still available?')->json('data.id');

    actAs('+94771234567');
    $this->withHeaders(fromWebsite())->getJson('/api/v1/me/blocks')->assertOk()->assertExactJson(['data' => []]);
    blockIn($id)->assertNoContent();
    $buyer = User::query()->whereHas('primaryPhone', fn ($q) => $q->where('e164', '+94770000001'))->sole();

    $this->withHeaders(fromWebsite())->getJson('/api/v1/me/blocks')->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $buyer->public_id)
        ->assertJsonPath('data.0.name', null);

    // Not someone else's block, and not an unknown member.
    $this->withHeaders(fromWebsite())->deleteJson('/api/v1/me/blocks/01M8FZX2RVG0TVW4JPENH73C27')->assertNotFound();
    $this->withHeaders(fromWebsite())->deleteJson("/api/v1/me/blocks/{$buyer->public_id}")->assertNoContent();
    $this->withHeaders(fromWebsite())->getJson('/api/v1/me/blocks')->assertExactJson(['data' => []]);
    viewChat($id)->assertJsonPath('data.status', 'open');
});
