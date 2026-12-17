<?php

declare(strict_types=1);

use App\Modules\Listings\Contracts\ListingLifecycle;
use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Listings\Models\Listing;
use App\Modules\Listings\Models\ListingDraft;
use App\Modules\Listings\Models\ListingMedia;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Support\TestPhotos;

/**
 * My ads (K-2-14, FR-L5, 09 §5.9): the seller's ads by status, and changing, pausing, marking
 * sold, renewing and deleting one. A change to the text, photos or fields goes back to review; a
 * new price shows at once [A]. A returned ad is fixed the same way and sent again (BR7).
 */
function mine(string $method, string $path, array $body = []): TestResponse
{
    return test()->withHeaders(fromWebsite())->json($method, "/api/v1/me/listings{$path}", $body);
}

function liveCar(array $details = []): Listing
{
    $id = (string) submitDraft(finishedCar($details))->assertCreated()->json('data.id');
    app(ListingLifecycle::class)->approve($id, 1);

    return Listing::query()->where('public_id', $id)->firstOrFail();
}

beforeEach(function (): void {
    Storage::fake('media');
    signInMemberByCode()->assertOk();
});

it('lists the member ads by status, with how many of each', function (): void {
    $live = liveCar();
    submitDraft(finishedCar(['price' => '47 lakhs']))->assertCreated();

    mine('GET', '')->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('meta.total', 2);
    mine('GET', '?status=live')->assertOk()->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $live->public_id)
        ->assertJsonPath('data.0.actions', ['edit' => true, 'pause' => true, 'resume' => false, 'sold' => true, 'renew' => false, 'delete' => true, 'reserve' => true]);
    mine('GET', '/counts')->assertOk()
        ->assertJsonPath('data.live', 1)
        ->assertJsonPath('data.pending_review', 1)
        ->assertJsonPath('data.sold', 0);
    mine('GET', '?status=draft')->assertUnprocessable();
});

it('pauses, resumes and marks an ad sold; renews it free once it has ended', function (): void {
    $ad = liveCar();

    mine('POST', "/{$ad->public_id}/pause")->assertOk()->assertJsonPath('data.status', 'paused')->assertJsonPath('data.actions.resume', true);
    mine('POST', "/{$ad->public_id}/resume")->assertOk()->assertJsonPath('data.status', 'live');
    mine('POST', "/{$ad->public_id}/renew")->assertStatus(409)->assertJsonPath('error.code', 'listing_move_not_allowed');

    $this->travel(61)->days();
    app(ListingLifecycle::class)->expireDue();
    mine('POST', "/{$ad->public_id}/renew")->assertOk()->assertJsonPath('data.status', 'live');
    expect($ad->refresh()->expires_at?->isFuture())->toBeTrue()->and($ad->renewed_count)->toBe(1);

    mine('POST', "/{$ad->public_id}/sold")->assertOk()->assertJsonPath('data.status', 'sold')->assertJsonPath('data.actions.edit', false);
});

it('shows a new price at once, and sends a change of the text back to review', function (): void {
    $ad = liveCar();
    $draft = mine('POST', "/{$ad->public_id}/edit")->assertCreated()
        ->assertJsonPath('data.listing_id', $ad->public_id)
        ->assertJsonPath('data.details.title', 'Toyota Axio 2017, one owner')
        ->assertJsonPath('data.missing', [])
        ->json('data.id');
    // Opening it again gives the same draft.
    expect(mine('POST', "/{$ad->public_id}/edit")->assertOk()->json('data.id'))->toBe($draft);

    saveDraft($draft, ['details' => carDetails(['price' => '46 lakhs'])])->assertOk();
    submitDraft($draft)->assertCreated()->assertJsonPath('data.status', 'live')->assertJsonPath('data.price.amount_minor', 460_000_000);
    expect($ad->refresh()->priceHistory)->toHaveCount(2)
        ->and(ListingDraft::query()->count())->toBe(0)
        ->and(Listing::query()->count())->toBe(1);

    $draft = mine('POST', "/{$ad->public_id}/edit")->json('data.id');
    saveDraft($draft, ['details' => carDetails(['price' => '46 lakhs', 'description' => 'Well kept, full service record at the agent. New tyres.'])])->assertOk();
    submitDraft($draft)->assertCreated()->assertJsonPath('data.status', 'pending_review');
    expect($ad->refresh()->description)->toBe('Well kept, full service record at the agent. New tyres.');

    // While it is in review it cannot change again.
    mine('POST', "/{$ad->public_id}/edit")->assertStatus(409)->assertJsonPath('error.code', 'edit_not_allowed');
});

it('changes the photos of an ad only when the change is saved', function (): void {
    $ad = liveCar();
    $old = $ad->media()->firstOrFail();
    $oldKey = (string) $old->storage_key;
    $draft = mine('POST', "/{$ad->public_id}/edit")->json('data.id');

    $new = uploadPhoto($draft, TestPhotos::jpeg(TestPhotos::noise(1200, 900, 991)))['id'];
    test()->withHeaders(fromWebsite())->deleteJson("/api/v1/posting/drafts/{$draft}/photos/{$old->public_id}")->assertNoContent();

    // Until saved, the ad keeps its photo and does not show the new one.
    expect(Storage::disk('media')->exists($oldKey))->toBeTrue()
        ->and($ad->media()->pluck('public_id')->all())->toBe([$old->public_id]);

    submitDraft($draft)->assertCreated()->assertJsonPath('data.status', 'pending_review')->assertJsonPath('data.photo_count', 1);
    expect($ad->refresh()->media()->pluck('public_id')->all())->toBe([$new])
        ->and(Storage::disk('media')->exists($oldKey))->toBeFalse()
        ->and($ad->cover_media_id)->toBe(ListingMedia::query()->where('public_id', $new)->value('id'));
});

it('leaves the ad as it was when the change is discarded', function (): void {
    $ad = liveCar();
    $old = $ad->media()->firstOrFail();
    $draft = mine('POST', "/{$ad->public_id}/edit")->json('data.id');
    uploadPhoto($draft, TestPhotos::jpeg(TestPhotos::noise(1200, 900, 992)));
    saveDraft($draft, ['details' => carDetails(['title' => 'A different title for this car'])])->assertOk();

    test()->withHeaders(fromWebsite())->deleteJson("/api/v1/posting/drafts/{$draft}")->assertNoContent();

    expect($ad->refresh()->status)->toBe(ListingStatus::Live)
        ->and($ad->title)->toBe('Toyota Axio 2017, one owner')
        ->and($ad->media()->pluck('public_id')->all())->toBe([$old->public_id])
        ->and(Storage::disk('media')->exists((string) $old->storage_key))->toBeTrue()
        ->and(ListingMedia::query()->whereNull('listing_id')->count())->toBe(0);
});

it('fixes a returned ad and sends it again', function (): void {
    $id = (string) submitDraft(finishedCar())->assertCreated()->json('data.id');
    app(ListingLifecycle::class)->returnToSeller($id, 1, 'C02', 'Write the model in the title, not only the brand.');
    mine('GET', "/{$id}")->assertJsonPath('data.actions.edit', true)->assertJsonPath('data.editing', null);

    $draft = mine('POST', "/{$id}/edit")->json('data.id');
    mine('GET', "/{$id}")->assertJsonPath('data.editing', $draft);
    saveDraft($draft, ['details' => carDetails(['title' => 'Toyota Axio G 2017, one owner'])])->assertOk();

    submitDraft($draft)->assertCreated()
        ->assertJsonPath('data.status', 'pending_review')
        ->assertJsonPath('data.title', 'Toyota Axio G 2017, one owner')
        ->assertJsonPath('data.history.*.status', ['pending_review', 'returned', 'pending_review']);
});

it('deletes an ad: it leaves the site and the list at once', function (): void {
    $ad = liveCar();
    mine('POST', "/{$ad->public_id}/edit")->assertCreated();

    mine('DELETE', "/{$ad->public_id}")->assertNoContent();

    mine('GET', '')->assertJsonCount(0, 'data');
    mine('GET', "/{$ad->public_id}")->assertNotFound();
    expect(ListingDraft::query()->count())->toBe(0)
        ->and(Listing::withTrashed()->whereKey($ad->id)->value('deleted_at'))->not->toBeNull();
    app('auth')->forgetGuards();
    test()->withHeaders(['Origin' => '', 'Referer' => ''])->getJson("/api/v1/ads/{$ad->public_id}")->assertNotFound();
});

it('keeps each member to their own ads', function (): void {
    $ad = liveCar();
    $this->travel(31)->seconds();
    signInMemberByCode('+94770000001')->assertOk();
    app('auth')->forgetGuards();

    foreach (['pause', 'sold', 'edit'] as $action) {
        mine('POST', "/{$ad->public_id}/{$action}")->assertNotFound();
    }
    mine('DELETE', "/{$ad->public_id}")->assertNotFound();
    mine('GET', '')->assertJsonCount(0, 'data');
    expect($ad->refresh()->status)->toBe(ListingStatus::Live);
});
