<?php

declare(strict_types=1);

use App\Modules\Identity\Contracts\StaffRole;
use App\Modules\Identity\Models\User;
use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Messaging\Models\Conversation;
use App\Modules\Messaging\Models\Message;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Page;

/*
 * Offers in chat (K-5-13, BUY-04), while `chat_offers` is on: either side offers a price in whole
 * rupees as a message; the other side accepts or declines it; a new offer replaces the open one.
 * It is never a payment (BR14): the ad and its price do not change.
 */

const OFFER_SELLER = '+94771234567';
const OFFER_BUYER = '+94770000001';

beforeEach(function (): void {
    config(['features.chat_offers.default' => true]);
    $this->seller = User::factory()->withPhone(OFFER_SELLER)->create(['display_name' => 'Chathura P.', 'created_at' => now()->subYear()]);
    $this->buyer = User::factory()->withPhone(OFFER_BUYER)->create(['display_name' => 'Nimal', 'created_at' => now()->subYear()]);
    $this->ad = chatAd($this->seller, ['price_minor' => 485_000_000]);
    actAs(OFFER_BUYER);
    $this->chat = (string) startChat($this->ad, 'Is it still available?')->json('data.id');
});

/** @param  array<string, mixed>  $extra */
function makeOffer(string $conversation, int $amount, array $extra = []): TestResponse
{
    return test()->withHeaders(fromWebsite())->postJson("/api/v1/conversations/{$conversation}/offers", ['amount' => $amount, ...$extra]);
}

function answerOffer(string $conversation, string $offer, string $answer): TestResponse
{
    return test()->withHeaders(fromWebsite())->postJson("/api/v1/conversations/{$conversation}/offers/{$offer}/{$answer}");
}

it('is closed while the chat_offers flag is off', function (): void {
    config(['features.chat_offers.default' => false]);
    makeOffer($this->chat, 4_500_000)->assertStatus(503)->assertJsonPath('error.code', 'feature_off');
});

it('lets the buyer offer a price and the seller accept it, without touching the ad', function (): void {
    $offer = makeOffer($this->chat, 4_500_000)->assertCreated()
        ->assertJsonPath('data.kind', 'offer')
        ->assertJsonPath('data.body', '')
        ->assertJsonPath('data.offer', ['amount_minor' => 450_000_000, 'currency' => 'LKR', 'status' => 'open', 'answers' => null])
        ->json('data.id');
    // Their own offer is not theirs to answer.
    answerOffer($this->chat, $offer, 'accept')->assertStatus(409)->assertJsonPath('error.code', 'offer_own');

    actAs(OFFER_SELLER);
    chatInbox()->assertOk()->assertJsonPath('data.0.last_message.kind', 'offer')->assertJsonPath('data.0.unread', 2);
    answerOffer($this->chat, $offer, 'accept')->assertCreated()
        ->assertJsonPath('data.kind', 'offer_answer')
        ->assertJsonPath('data.offer', ['amount_minor' => 450_000_000, 'currency' => 'LKR', 'status' => 'accepted', 'answers' => $offer]);
    answerOffer($this->chat, $offer, 'decline')->assertStatus(409)->assertJsonPath('error.code', 'offer_closed')
        ->assertJsonPath('error.message', 'This offer is no longer open.');

    $messages = test()->withHeaders(fromWebsite())->getJson("/api/v1/conversations/{$this->chat}")->assertOk()->json('data.messages');
    expect(array_column($messages, 'kind'))->toBe(['text', 'offer', 'offer_answer'])
        ->and($messages[1]['offer']['status'])->toBe('accepted')
        ->and($this->ad->fresh()?->price_minor)->toBe(485_000_000)
        ->and($this->ad->fresh()?->status)->toBe(ListingStatus::Live)
        ->and(Conversation::query()->sole()->buyer_unread)->toBe(1);
});

it('lets the seller decline, and offer their own price back, which replaces the open offer', function (): void {
    $first = makeOffer($this->chat, 4_000_000)->assertCreated()->json('data.id');
    actAs(OFFER_SELLER);
    answerOffer($this->chat, $first, 'decline')->assertCreated()->assertJsonPath('data.offer.status', 'declined');

    $counter = makeOffer($this->chat, 4_700_000)->assertCreated()->json('data.id');
    actAs(OFFER_BUYER);
    $second = makeOffer($this->chat, 4_600_000)->assertCreated()->json('data.id');

    $status = fn (string $id): string => (string) Message::query()->where('public_id', $id)->sole()->meta['offer']['status'];
    expect($status($first))->toBe('declined')->and($status($counter))->toBe('replaced')->and($status($second))->toBe('open');
    answerOffer($this->chat, $counter, 'accept')->assertStatus(409)->assertJsonPath('error.code', 'offer_closed');
});

it('stores an offer once when it is sent again with the same key', function (): void {
    $key = '0123456789abcdef0123';
    $id = makeOffer($this->chat, 4_500_000, ['client_key' => $key])->assertCreated()->json('data.id');
    makeOffer($this->chat, 4_500_000, ['client_key' => $key])->assertOk()->assertJsonPath('data.id', $id);

    expect(Message::query()->where('kind', Message::OFFER)->count())->toBe(1);
});

it('refuses an offer that is not a sensible price, in the member\'s language', function (): void {
    makeOffer($this->chat, 0)->assertStatus(422);
    test()->withHeaders(fromWebsite())->postJson("/api/v1/conversations/{$this->chat}/offers", ['amount' => '4500.50'])->assertStatus(422);
    makeOffer($this->chat, 2_000_000_000)->assertStatus(422)->assertJsonPath('error.code', 'offer_invalid')
        ->assertJsonPath('error.message', 'Give a price in whole rupees, from 1 to 1,000,000,000.');
    test()->withHeaders([...fromWebsite(), 'X-Locale' => 'si'])->postJson("/api/v1/conversations/{$this->chat}/offers", ['amount' => 2_000_000_000])
        ->assertStatus(422)->assertJsonPath('error.message', 'රුපියල් 1 සිට 1,000,000,000 දක්වා සම්පූර්ණ රුපියල් වලින් මිලක් දෙන්න.');
});

it('takes no offer for an ad that left the site, from a stranger, or past the limit', function (): void {
    actAs('+94770000009');
    makeOffer($this->chat, 4_500_000)->assertNotFound();

    actAs(OFFER_BUYER);
    config(['limits.limits.chat_offers' => [['max' => 1, 'per' => 3600, 'by' => 'user']]]);
    makeOffer($this->chat, 4_500_000)->assertCreated();
    makeOffer($this->chat, 4_400_000)->assertStatus(429);
    expect((string) makeOffer($this->chat, 4_400_000)->json('error.message'))->toStartWith('You have made many offers in a short time.');

    config(['limits.limits.chat_offers' => [['max' => 50, 'per' => 3600, 'by' => 'user']]]);
    $this->ad->update(['status' => ListingStatus::Sold, 'sold_at' => now()]);
    makeOffer($this->chat, 4_300_000)->assertStatus(409)->assertJsonPath('error.code', 'offer_ad_ended');
});

it('shows staff an offer in words when the conversation is reported', function (): void {
    $offer = makeOffer($this->chat, 4_500_000)->assertCreated()->json('data.id');
    actAs(OFFER_SELLER);
    answerOffer($this->chat, $offer, 'decline')->assertCreated();
    test()->withHeaders(fromWebsite())->postJson('/api/v1/reports', ['target' => 'conversation', 'id' => $this->chat, 'reason' => 'scam', 'details' => 'A strange offer.'])->assertSuccessful();

    signInAsStaff(staffMember(StaffRole::Moderator));
    $case = '';
    $this->get('/staff/moderation/reports')->assertOk()->assertInertia(function (Page $page) use (&$case): void {
        $case = basename((string) $page->toArray()['props']['reports']['rows'][0]['url']);
    });
    $this->get("/staff/moderation/reports/{$case}")->assertOk()->assertInertia(function (Page $page): void {
        $texts = array_column($page->toArray()['props']['conversation']['messages'], 'text');
        expect($texts)->toContain('Offered Rs. 4,500,000')->toContain('Declined the offer of Rs. 4,500,000');
    });
});
