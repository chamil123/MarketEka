<?php

declare(strict_types=1);

use App\Modules\Identity\Contracts\ReplyFacts;
use App\Modules\Identity\Contracts\TrustFacts;
use App\Modules\Identity\Models\MemberReplyStat;
use App\Modules\Identity\Models\User;
use App\Modules\Listings\Contracts\AdCards;
use App\Modules\Messaging\Models\Conversation;
use App\Shared\I18n\Locale;
use Carbon\CarbonImmutable;

/**
 * Trust facts (K-4-09, TRS-05): the seller's first answer is recorded in each conversation, and
 * every night how each seller answers buyers is computed from them: how many conversations, how
 * many answered, how long they usually took. Buyers see it on the ad page and in chat once there
 * is enough to say, while the `reply_facts` flag is on. Cards show whether the seller proved a
 * phone number.
 */
function conversationOf(User $seller, CarbonImmutable $started, ?int $repliedAfterMinutes, string $status = 'open'): Conversation
{
    $buyer = User::factory()->create();

    return Conversation::query()->create([
        'listing_id' => chatAd($seller)->id, 'buyer_id' => $buyer->id, 'seller_id' => $seller->id, 'status' => $status,
        'created_at' => $started, 'updated_at' => $started, 'last_message_at' => $started,
        'first_reply_at' => $repliedAfterMinutes === null ? null : $started->addMinutes($repliedAfterMinutes),
    ]);
}

beforeEach(function (): void {
    $this->seller = User::factory()->withPhone('+94771234567')->create(['display_name' => 'Chathura P.']);
    $this->ad = chatAd($this->seller);
});

it('records when the seller first answers, and only then', function (): void {
    actAs('+94770000001');
    $id = startChat($this->ad, 'Is it still available?')->json('data.id');
    chatSend($id, 'Hello?')->assertCreated();
    expect(Conversation::query()->sole()->first_reply_at)->toBeNull();

    $this->travel(40)->minutes();
    actAs('+94771234567');
    chatSend($id, 'Yes, it is.')->assertCreated();
    $first = Conversation::query()->sole()->first_reply_at;
    $this->travel(2)->hours();
    chatSend($id, 'Come on Saturday.')->assertCreated();

    expect($first)->not->toBeNull()
        ->and(Conversation::query()->sole()->first_reply_at?->equalTo($first))->toBeTrue();
});

it('computes every night how each seller answers, over the settled conversations of the window', function (): void {
    $now = CarbonImmutable::now();
    foreach ([[10, 30], [9, 50], [8, 70], [7, 200], [5, 20], [3, null]] as [$days, $minutes]) {
        conversationOf($this->seller, $now->subDays($days), $minutes);
    }
    conversationOf($this->seller, $now->subHours(2), null);           // not settled yet
    conversationOf($this->seller, $now->subDays(100), 5);             // outside the window
    conversationOf($this->seller, $now->subDays(4), null, 'blocked'); // blocked: spam, not owed an answer
    $quiet = User::factory()->create();
    conversationOf($quiet, $now->subDays(6), null);
    MemberReplyStat::query()->create(['user_id' => User::factory()->create()->id, 'conversations' => 9, 'replied' => 9, 'typical_seconds' => 60, 'computed_at' => $now]);

    $this->artisan('messaging:reply-facts')->assertSuccessful();

    expect(MemberReplyStat::query()->find($this->seller->id)?->only(['conversations', 'replied', 'typical_seconds']))->toBe(['conversations' => 6, 'replied' => 5, 'typical_seconds' => 50 * 60])
        ->and(MemberReplyStat::query()->find($quiet->id)?->only(['conversations', 'replied', 'typical_seconds']))->toBe(['conversations' => 1, 'replied' => 0, 'typical_seconds' => null])
        // Replaced as a whole: a member with no conversation in the window has no facts.
        ->and(MemberReplyStat::query()->count())->toBe(2);
});

it('words the speed and the rate as buyers read them', function (): void {
    expect((new ReplyFacts(10, 9, 3_000))->shown())->toBe(['speed' => 'hour', 'rate' => 90])
        ->and((new ReplyFacts(3, 2, 3_601))->shown())->toBe(['speed' => 'hours', 'rate' => 67])
        ->and((new ReplyFacts(6, 6, 20_000))->speed())->toBe('day')
        ->and((new ReplyFacts(6, 1, 100_000))->speed())->toBe('days')
        ->and((new ReplyFacts(6, 0, null))->shown())->toBe(['speed' => 'days', 'rate' => 0]);
});

it('shows the facts on the ad page and in chat once there is enough to say, while the flag is on', function (): void {
    actAs('+94770000001');
    $chat = startChat($this->ad, 'Is it still available?')->json('data.id');
    app(TrustFacts::class)->recordReplies([$this->seller->id => new ReplyFacts(4, 4, 600)]);
    $ad = fn () => test()->withHeaders(['Origin' => '', 'Referer' => '', 'X-Locale' => 'en'])->getJson("/api/v1/ads/{$this->ad->public_id}")->assertOk();
    $view = fn () => test()->withHeaders(fromWebsite())->getJson("/api/v1/conversations/{$chat}")->assertOk();

    // Off at launch: collected, not shown.
    $view()->assertJsonPath('data.other.response', null)->assertJsonPath('data.other.phone_verified', true);

    config(['features.reply_facts.default' => true]);
    // Too few conversations to mean something.
    $view()->assertJsonPath('data.other.response', null);

    app(TrustFacts::class)->recordReplies([$this->seller->id => new ReplyFacts(8, 7, 5_400)]);
    $view()->assertJsonPath('data.other.response', ['speed' => 'hours', 'rate' => 88]);
    $ad()->assertJsonPath('data.seller.response', ['speed' => 'hours', 'rate' => 88])
        ->assertJsonPath('data.seller.phone_verified', true);
});

it('says on each card whether the seller proved a phone number', function (): void {
    $unverified = chatAd(User::factory()->create(), ['title' => 'Honda Fit 2014']);

    $cards = app(AdCards::class)->of([$this->ad->public_id, $unverified->public_id], Locale::English);

    expect($cards[$this->ad->public_id]->sellerPhoneVerified)->toBeTrue()
        ->and($cards[$unverified->public_id]->sellerPhoneVerified)->toBeFalse();
});
