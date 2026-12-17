<?php

declare(strict_types=1);

use App\Modules\Catalogue\Contracts\AdType;
use App\Modules\Listings\Contracts\Drafts;
use App\Modules\Listings\Events\DraftDetailsSaved;
use App\Modules\Listings\Events\DraftPhotoReady;
use App\Modules\Listings\Models\ListingDraft;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Tests\Support\TestPhotos;

/**
 * What Listings tells other modules about drafts (D29): an event when a photo is ready and when
 * the details are saved, and the Drafts contract (the facts and the ready photos' thumbnails).
 */
beforeEach(function (): void {
    Storage::fake('media');
    signInMemberByCode()->assertOk();
    $this->draft = test()->withHeaders(fromWebsite())->postJson('/api/v1/posting/drafts', ['category' => 'cars', 'ad_type' => 'sell'])->assertCreated()->json('data.id');
});

it('says when each photo of a draft is ready, also once the draft is past the photos step', function (): void {
    Event::fake([DraftPhotoReady::class]);

    uploadPhoto($this->draft);
    uploadPhoto($this->draft);

    Event::assertDispatchedTimes(DraftPhotoReady::class, 2);
    Event::assertDispatched(DraftPhotoReady::class, fn (DraftPhotoReady $event): bool => $event->draftPublicId === $this->draft);
    expect(ListingDraft::query()->sole()->step)->toBe(3);
});

it('says when the details are saved, with the values as stored', function (): void {
    Event::fake([DraftDetailsSaved::class]);

    saveDraft($this->draft, ['details' => carDetails()])->assertOk();

    Event::assertDispatched(DraftDetailsSaved::class, fn (DraftDetailsSaved $event): bool => $event->draftPublicId === $this->draft
        && $event->values['vehicle_brand'] === 'toyota'
        && $event->values['vehicle_model'] === 'toyota_axio');
});

it('says nothing when the details are refused', function (): void {
    Event::fake([DraftDetailsSaved::class]);

    saveDraft($this->draft, ['details' => carDetails(['price' => 'call me'])])->assertUnprocessable();

    Event::assertNotDispatched(DraftDetailsSaved::class);
});

it('gives the facts of a draft and nothing for one that does not exist', function (): void {
    uploadPhoto($this->draft);
    saveDraft($this->draft, ['details' => carDetails()])->assertOk();
    $draft = ListingDraft::query()->sole();

    $facts = app(Drafts::class)->find($this->draft);

    expect($facts)->not->toBeNull()
        ->and($facts?->publicId)->toBe($this->draft)
        ->and($facts?->userId)->toBe($draft->user_id)
        ->and($facts?->categoryId)->toBe($draft->category_id)
        ->and($facts?->adType)->toBe(AdType::Sell)
        ->and($facts?->isNew)->toBeTrue()
        ->and($facts?->values['vehicle_brand'] ?? null)->toBe('toyota')
        ->and($facts?->readyPhotos)->toBe(1)
        ->and(app(Drafts::class)->find('01JNOTADRAFT0000000000000A'))->toBeNull();
});

it('gives the thumbnails of ready photos, cover first, at most as many as asked', function (): void {
    $first = uploadPhoto($this->draft, TestPhotos::jpeg(TestPhotos::plain(1600, 1200)));
    uploadPhoto($this->draft);
    uploadPhoto($this->draft);

    $thumbnails = app(Drafts::class)->readyThumbnails($this->draft, 2);
    $cover = (string) Storage::disk('media')->get((string) photoRow((string) $first['id'])->thumb_key);

    expect($thumbnails)->toHaveCount(2)
        ->and($thumbnails[0])->toBe($cover)
        ->and(getimagesizefromstring($thumbnails[0])[0] ?? null)->toBe(480)
        ->and(app(Drafts::class)->readyThumbnails($this->draft, 0))->toBe([])
        ->and(app(Drafts::class)->readyThumbnails('01JNOTADRAFT0000000000000A', 4))->toBe([]);
});

it('leaves out a photo whose file is gone', function (): void {
    $photo = uploadPhoto($this->draft);
    uploadPhoto($this->draft);
    Storage::disk('media')->delete((string) photoRow((string) $photo['id'])->thumb_key);

    expect(app(Drafts::class)->readyThumbnails($this->draft, 4))->toHaveCount(1);
});
