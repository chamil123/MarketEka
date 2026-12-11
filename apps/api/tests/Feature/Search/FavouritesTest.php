<?php

declare(strict_types=1);

use App\Modules\Identity\Models\User;
use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Search\Models\Favourite;
use Illuminate\Testing\TestResponse;

/**
 * Saved ads (K-4-11, BUY-01): a member saves an ad on the site with its heart, and keeps it in their
 * list whatever becomes of it; the website asks which ads are saved to draw the hearts.
 */
function favourite(string $method, string $path = ''): TestResponse
{
    return test()->withHeaders(fromWebsite())->json($method, "/api/v1/me/favourites{$path}");
}

beforeEach(function (): void {
    $this->seller = User::factory()->withPhone('+94771234567')->create();
    $this->axio = chatAd($this->seller, ['title' => 'Toyota Axio 2017', 'price_minor' => 485_000_000]);
    $this->fit = chatAd($this->seller, ['title' => 'Honda Fit 2014']);
});

it('is for signed-in members only', function (): void {
    favourite('GET')->assertUnauthorized();
    favourite('GET', '/ids')->assertUnauthorized();
    favourite('PUT', "/{$this->axio->public_id}")->assertUnauthorized();
});

it('saves an ad on the site once, with its price, and removes it', function (): void {
    actAs('+94770000001');
    favourite('PUT', "/{$this->axio->public_id}")->assertNoContent();
    $this->travel(1)->minutes();
    favourite('PUT', "/{$this->fit->public_id}")->assertNoContent();
    favourite('PUT', "/{$this->axio->public_id}")->assertNoContent();

    expect(Favourite::query()->count())->toBe(2)
        ->and(Favourite::query()->where('listing_id', $this->axio->id)->value('price_at_save_minor'))->toBe(485_000_000);
    favourite('GET', '/ids')->assertOk()->assertExactJson(['data' => [$this->fit->public_id, $this->axio->public_id]]);

    favourite('DELETE', "/{$this->fit->public_id}")->assertNoContent();
    favourite('DELETE', "/{$this->fit->public_id}")->assertNoContent();
    favourite('GET', '/ids')->assertExactJson(['data' => [$this->axio->public_id]]);
});

it('saves only an ad on the site, and only so many', function (): void {
    $held = chatAd($this->seller, ['status' => ListingStatus::PendingReview]);
    actAs('+94770000001');
    favourite('PUT', "/{$held->public_id}")->assertNotFound();
    favourite('PUT', '/01M8FZX2RVG0TVW4JPENH73C27')->assertNotFound();

    config(['search.favourites.max' => 1]);
    favourite('PUT', "/{$this->axio->public_id}")->assertNoContent();
    favourite('PUT', "/{$this->fit->public_id}")->assertStatus(409)
        ->assertJsonPath('error.code', 'favourites_full')
        ->assertJsonPath('error.message', 'You can keep at most 1 saved ads. Remove some to save this one.');
});

it('lists the saved ads, the newest saved first, each as it is now', function (): void {
    config(['search.favourites.per_page' => 1]);
    actAs('+94770000001');
    favourite('PUT', "/{$this->axio->public_id}")->assertNoContent();
    $this->travel(1)->minutes();
    favourite('PUT', "/{$this->fit->public_id}")->assertNoContent();
    $this->fit->update(['status' => ListingStatus::Sold, 'sold_at' => now()]);

    favourite('GET')->assertOk()
        ->assertJsonPath('data.total', 2)
        ->assertJsonPath('data.last_page', 2)
        ->assertJsonPath('data.ads.0.ad.id', $this->fit->public_id)
        ->assertJsonPath('data.ads.0.ad.title', 'Honda Fit 2014')
        ->assertJsonPath('data.ads.0.available', false)
        ->assertJsonPath('data.ads.0.shown', true);
    favourite('GET', '?page=2')->assertJsonPath('data.ads.0.ad.id', $this->axio->public_id)->assertJsonPath('data.ads.0.available', true);

    // Another member's list is their own.
    actAs('+94770000002');
    favourite('GET')->assertJsonPath('data.total', 0);
    favourite('GET', '/ids')->assertExactJson(['data' => []]);
});

it('never shows a saver the words of an edit waiting for review, or of a removed ad', function (): void {
    actAs('+94770000001');
    favourite('PUT', "/{$this->axio->public_id}")->assertNoContent();
    // The seller edits the title; the ad goes back for review.
    $this->axio->update(['title' => 'Pay a deposit first, WhatsApp 077 999 8888', 'status' => ListingStatus::PendingReview]);

    favourite('GET')->assertOk()
        ->assertJsonPath('data.ads.0.ad.id', $this->axio->public_id)
        ->assertJsonPath('data.ads.0.ad.title', '')
        ->assertJsonPath('data.ads.0.ad.price', null)
        ->assertJsonPath('data.ads.0.ad.place', null)
        ->assertJsonPath('data.ads.0.shown', false)
        ->assertJsonPath('data.ads.0.available', false);

    $this->axio->update(['status' => ListingStatus::Removed]);
    expect(json_encode(favourite('GET')->json()))->not->toContain('deposit');
});

it('counts saving and removing against the favourites limit', function (): void {
    config(['limits.limits.favourites' => [['max' => 2, 'per' => 3_600, 'by' => 'user']]]);
    actAs('+94770000001');
    favourite('PUT', "/{$this->axio->public_id}")->assertNoContent();
    favourite('DELETE', "/{$this->axio->public_id}")->assertNoContent();
    favourite('PUT', "/{$this->axio->public_id}")->assertStatus(429);
});
