<?php

declare(strict_types=1);

use App\Modules\Identity\Models\User;
use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Listings\Events\ListingUpdated;
use App\Modules\Listings\Models\Listing;
use App\Modules\Notifications\Contracts\NoticeType;
use App\Modules\Notifications\Models\MemberNotification;
use App\Modules\Search\Models\Favourite;

/**
 * Price-drop alerts (K-5-16, BUY-03): a member who saved an ad is told once when it costs less
 * than the lowest price they know, and the list of saved ads says what it cost before.
 */
function reprice(Listing $ad, int $minor): void
{
    $ad->update(['price_minor' => $minor]);
    event(new ListingUpdated($ad->id, $ad->public_id, $ad->user_id));
}

/** @return list<MemberNotification> */
function priceNotices(User $member): array
{
    return MemberNotification::query()->where('user_id', $member->id)->where('type', NoticeType::PriceDropped)->orderBy('id')->get()->all();
}

beforeEach(function (): void {
    $this->seller = User::factory()->withPhone('+94771234567')->create();
    $this->axio = chatAd($this->seller, ['title' => 'Toyota Axio 2017', 'price_minor' => 485_000_000]);
    actAs('+94770000001');
    $this->me = User::query()->whereKeyNot($this->seller->id)->sole();
    test()->withHeaders(fromWebsite())->putJson("/api/v1/me/favourites/{$this->axio->public_id}")->assertNoContent();
});

it('tells the member who saved an ad when its price goes down, with both prices', function (): void {
    reprice($this->axio, 450_000_000);

    $notices = priceNotices($this->me);
    expect($notices)->toHaveCount(1)
        ->and($notices[0]->data)->toMatchArray(['listing' => $this->axio->public_id, 'title' => 'Toyota Axio 2017', 'amount' => 450_000_000, 'was' => 485_000_000])
        ->and(Favourite::query()->sole()->price_alerted_minor)->toBe(450_000_000);

    test()->withHeaders(fromWebsite())->getJson('/api/v1/me/notifications')->assertOk()
        ->assertJsonPath('data.0.type', 'price_dropped')
        ->assertJsonPath('data.0.text', 'The price of “Toyota Axio 2017” went down from Rs. 4,850,000 to Rs. 4,500,000.')
        ->assertJsonPath('data.0.path', "/ad/{$this->axio->public_id}");
});

it('words the alert in Sinhala and Tamil', function (string $locale): void {
    reprice($this->axio, 450_000_000);

    $text = test()->withHeaders([...fromWebsite(), 'X-Locale' => $locale])->getJson('/api/v1/me/notifications')->assertOk()->json('data.0.text');
    expect($text)->toContain('Toyota Axio 2017')->toContain('4,850,000')->toContain('4,500,000')->not->toContain('went down');
})->with(['si', 'ta']);

it('says nothing for a higher price, the same price, or a change that is not the price', function (): void {
    reprice($this->axio, 500_000_000);
    reprice($this->axio, 485_000_000);
    $this->axio->update(['negotiable' => true]);
    event(new ListingUpdated($this->axio->id, $this->axio->public_id, $this->axio->user_id));

    expect(priceNotices($this->me))->toBeEmpty();
});

it('does not call a price put up and brought back down a drop', function (): void {
    reprice($this->axio, 450_000_000);
    $this->travel(2)->days();
    reprice($this->axio, 520_000_000);
    $this->travel(2)->days();
    reprice($this->axio, 460_000_000);

    expect(priceNotices($this->me))->toHaveCount(1);

    $this->travel(2)->days();
    reprice($this->axio, 440_000_000);
    $notices = priceNotices($this->me);
    expect($notices)->toHaveCount(2)->and($notices[1]->data)->toMatchArray(['amount' => 440_000_000, 'was' => 450_000_000]);
});

it('tells once a day for one saved ad, and leaves out a drop too small to matter', function (): void {
    reprice($this->axio, 450_000_000);
    reprice($this->axio, 400_000_000);
    expect(priceNotices($this->me))->toHaveCount(1);

    $this->travel(25)->hours();
    // Under 1% of the price the member knows.
    reprice($this->axio, 449_000_000);
    expect(priceNotices($this->me))->toHaveCount(1);

    reprice($this->axio, 400_000_000);
    expect(priceNotices($this->me))->toHaveCount(2);
});

it('tells nobody while the ad is off the site, when alerts are off, or the seller of their own ad', function (): void {
    $this->axio->update(['status' => ListingStatus::Paused]);
    reprice($this->axio, 450_000_000);
    expect(priceNotices($this->me))->toBeEmpty();

    $this->axio->update(['status' => ListingStatus::Live]);
    config(['search.favourites.price_alerts.on' => false]);
    reprice($this->axio, 440_000_000);
    expect(priceNotices($this->me))->toBeEmpty();

    config(['search.favourites.price_alerts.on' => true]);
    Favourite::query()->insert(['user_id' => $this->seller->id, 'listing_id' => $this->axio->id, 'listing_public_id' => $this->axio->public_id, 'price_at_save_minor' => 485_000_000, 'created_at' => now()]);
    reprice($this->axio, 430_000_000);
    expect(priceNotices($this->me))->toHaveCount(1)->and(priceNotices($this->seller))->toBeEmpty();
});

it('shows in the saved ads what a cheaper ad cost when it was saved', function (): void {
    $list = fn () => test()->withHeaders(fromWebsite())->getJson('/api/v1/me/favourites')->assertOk();
    $list()->assertJsonPath('data.ads.0.price_was_minor', null);

    reprice($this->axio, 450_000_000);
    $list()->assertJsonPath('data.ads.0.price_was_minor', 485_000_000)->assertJsonPath('data.ads.0.ad.price.amount_minor', 450_000_000);

    reprice($this->axio, 490_000_000);
    $list()->assertJsonPath('data.ads.0.price_was_minor', null);
});
