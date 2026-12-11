<?php

declare(strict_types=1);

use App\Modules\Identity\Models\User;
use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Search\Models\RecentlyViewed;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Testing\TestResponse;

/**
 * Recently viewed ads (K-4-15, SRC-10): a member's are kept on the server, the latest first, at
 * most 50 for 90 days; a guest's stay on their device, drawn by public id, and join the member's
 * list when they sign in.
 */
function viewed(string $method, string $path = '', array $body = []): TestResponse
{
    return test()->withHeaders(fromWebsite())->json($method, "/api/v1/me/recently-viewed{$path}", $body);
}

/** @return list<string> the public ids in the member's list, in order */
function viewedIds(): array
{
    return array_column(array_column(viewed('GET')->assertOk()->json('data'), 'ad'), 'id');
}

beforeEach(function (): void {
    $this->seller = User::factory()->withPhone('+94771234567')->create();
    $this->axio = chatAd($this->seller, ['title' => 'Toyota Axio 2017', 'price_minor' => 485_000_000]);
    $this->fit = chatAd($this->seller, ['title' => 'Honda Fit 2014']);
    $this->vitz = chatAd($this->seller, ['title' => 'Toyota Vitz 2016']);
});

it('is for signed-in members only, but the cards of a guest\'s list', function (): void {
    viewed('GET')->assertUnauthorized();
    viewed('PUT', "/{$this->axio->public_id}")->assertUnauthorized();
    viewed('POST', '', ['views' => []])->assertUnauthorized();
    viewed('DELETE')->assertUnauthorized();
    viewed('DELETE', "/{$this->axio->public_id}")->assertUnauthorized();

    $this->getJson("/api/v1/ads/cards?ids={$this->axio->public_id}")->assertOk()->assertJsonPath('data.0.ad.title', 'Toyota Axio 2017');
});

it('keeps the ads a member opens, the latest first, an ad once', function (): void {
    actAs('+94770000001');
    viewed('PUT', "/{$this->axio->public_id}")->assertNoContent();
    $this->travel(1)->minutes();
    viewed('PUT', "/{$this->fit->public_id}")->assertNoContent();
    $this->travel(1)->minutes();
    viewed('PUT', "/{$this->axio->public_id}")->assertNoContent();

    expect(viewedIds())->toBe([$this->axio->public_id, $this->fit->public_id])
        ->and(RecentlyViewed::query()->count())->toBe(2);
    viewed('GET')->assertJsonPath('data.0.available', true)
        ->assertJsonPath('data.0.ad.price.amount_minor', 485_000_000)
        ->assertJsonPath('data.0.viewed_at', now()->toIso8601ZuluString());
});

it('keeps only ads whose page can be opened, and not the member\'s own', function (): void {
    $waiting = chatAd($this->seller, ['status' => ListingStatus::PendingReview]);
    actAs('+94770000001');
    viewed('PUT', "/{$waiting->public_id}")->assertNotFound()->assertJsonPath('error.code', 'not_found');
    viewed('PUT', '/01M8FZX2RVG0TVW4JPENH73C27')->assertNotFound();

    actAs('+94771234567');
    viewed('PUT', "/{$this->axio->public_id}")->assertNoContent();
    expect(viewedIds())->toBe([]);
});

it('shows each ad as it is now, and leaves out one whose page is gone', function (): void {
    actAs('+94770000001');
    foreach ([$this->axio, $this->fit, $this->vitz] as $ad) {
        viewed('PUT', "/{$ad->public_id}")->assertNoContent();
        $this->travel(1)->minutes();
    }
    $this->fit->update(['status' => ListingStatus::Sold, 'sold_at' => now()]);
    $this->vitz->update(['status' => ListingStatus::Removed]);

    viewed('GET')->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.ad.id', $this->fit->public_id)
        ->assertJsonPath('data.0.available', false)
        ->assertJsonPath('data.1.ad.id', $this->axio->public_id);
});

it('keeps at most 50, and each for 90 days', function (): void {
    config(['search.recently_viewed.max' => 2]);
    actAs('+94770000001');
    foreach ([$this->axio, $this->fit, $this->vitz] as $ad) {
        viewed('PUT', "/{$ad->public_id}")->assertNoContent();
        $this->travel(1)->minutes();
    }
    expect(viewedIds())->toBe([$this->vitz->public_id, $this->fit->public_id])
        ->and(RecentlyViewed::query()->count())->toBe(2);

    $this->travel(89)->days();
    viewed('PUT', "/{$this->vitz->public_id}")->assertNoContent();
    $this->travel(2)->days();
    expect(viewedIds())->toBe([$this->vitz->public_id]);

    Artisan::call('retention:run');
    expect(RecentlyViewed::query()->pluck('listing_id')->all())->toBe([$this->vitz->id]);
});

it('adds what a guest viewed on the device when they sign in, keeping the later time', function (): void {
    actAs('+94770000001');
    viewed('PUT', "/{$this->axio->public_id}")->assertNoContent();
    $this->travel(10)->minutes();

    viewed('POST', '', ['views' => [
        ['id' => $this->fit->public_id, 'viewed_at' => now()->subMinutes(5)->toIso8601ZuluString()],
        // Viewed earlier on the device than on the account: the account's time stays.
        ['id' => $this->axio->public_id, 'viewed_at' => now()->subMinutes(20)->toIso8601ZuluString()],
        // Too long ago, gone from the site, unknown, or the member's own: left out without an error.
        ['id' => $this->vitz->public_id, 'viewed_at' => now()->subDays(91)->toIso8601ZuluString()],
        ['id' => '01M8FZX2RVG0TVW4JPENH73C27', 'viewed_at' => now()->toIso8601ZuluString()],
    ]])->assertNoContent();

    expect(viewedIds())->toBe([$this->fit->public_id, $this->axio->public_id]);

    // A time to come counts as now.
    viewed('POST', '', ['views' => [['id' => $this->vitz->public_id, 'viewed_at' => now()->addYear()->toIso8601ZuluString()]]])->assertNoContent();
    expect(viewedIds()[0])->toBe($this->vitz->public_id);
    viewed('GET')->assertJsonPath('data.0.viewed_at', now()->toIso8601ZuluString());
});

it('refuses a device list that is not one', function (array $body): void {
    actAs('+94770000001');
    viewed('POST', '', $body)->assertStatus(422)->assertJsonPath('error.code', 'validation_failed');
})->with([
    'no views' => [[]],
    'not an id' => [['views' => [['id' => '../admin', 'viewed_at' => '2026-12-06T10:00:00Z']]]],
    'not a time' => [['views' => [['id' => '01M8FZX2RVG0TVW4JPENH73C27', 'viewed_at' => 'yesterday-ish']]]],
    'too many' => [['views' => array_fill(0, 51, ['id' => '01M8FZX2RVG0TVW4JPENH73C27', 'viewed_at' => '2026-12-06T10:00:00Z'])]],
]);

it('lets a member clear their list, and keeps one member\'s from another', function (): void {
    actAs('+94770000001');
    viewed('PUT', "/{$this->axio->public_id}")->assertNoContent();

    actAs('+94770000002');
    viewed('PUT', "/{$this->fit->public_id}")->assertNoContent();
    expect(viewedIds())->toBe([$this->fit->public_id]);
    viewed('DELETE')->assertNoContent();
    expect(viewedIds())->toBe([]);

    actAs('+94770000001');
    expect(viewedIds())->toBe([$this->axio->public_id]);
});

it('lets a member take one ad off their list, and only their own', function (): void {
    actAs('+94770000001');
    viewed('PUT', "/{$this->axio->public_id}")->assertNoContent();

    actAs('+94770000002');
    viewed('PUT', "/{$this->axio->public_id}")->assertNoContent();
    $this->travel(1)->minutes();
    viewed('PUT', "/{$this->fit->public_id}")->assertNoContent();
    viewed('DELETE', "/{$this->axio->public_id}")->assertNoContent();
    viewed('DELETE', "/{$this->vitz->public_id}")->assertNoContent();
    expect(viewedIds())->toBe([$this->fit->public_id]);

    actAs('+94770000001');
    expect(viewedIds())->toBe([$this->axio->public_id]);
    viewed('DELETE', '/not-an-id')->assertNotFound();
});

it('draws a guest\'s list from the ids on their device, in their order, in the page\'s language', function (): void {
    $this->fit->update(['status' => ListingStatus::Sold, 'sold_at' => now()]);
    $this->vitz->update(['status' => ListingStatus::Removed]);
    $ids = implode(',', [$this->fit->public_id, $this->vitz->public_id, '01M8FZX2RVG0TVW4JPENH73C27', $this->axio->public_id]);

    $this->getJson("/api/v1/ads/cards?ids={$ids}", ['Accept-Language' => 'si'])->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.ad.id', $this->fit->public_id)
        ->assertJsonPath('data.0.available', false)
        ->assertJsonPath('data.0.viewed_at', null)
        ->assertJsonPath('data.1.ad.id', $this->axio->public_id);

    $this->getJson('/api/v1/ads/cards?ids=not-an-id')->assertStatus(422);
    $this->getJson('/api/v1/ads/cards')->assertStatus(422);
});

it('counts what a member records against a limit', function (): void {
    config(['limits.limits.recently_viewed' => [['max' => 1, 'per' => 3_600, 'by' => 'user']]]);
    actAs('+94770000001');
    viewed('PUT', "/{$this->axio->public_id}")->assertNoContent();
    viewed('PUT', "/{$this->fit->public_id}")->assertStatus(429)->assertJsonPath('error.code', 'too_many_requests');
});
