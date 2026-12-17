<?php

declare(strict_types=1);

use App\Modules\Listings\Contracts\PhotoStatus;
use App\Modules\Listings\Models\ListingDraft;
use App\Modules\Listings\Models\ListingMedia;
use Illuminate\Support\Facades\Storage;
use Tests\Support\TestPhotos;

/**
 * Step 2 of posting, the photos (K-2-03, K-2-05): an upload URL, the upload without cookies, the
 * processing into a clean copy without metadata (K-2-04), the limits, the order, and the clean-up.
 */
beforeEach(function (): void {
    Storage::fake('media');
    signInMemberByCode()->assertOk();
    $this->draft = test()->withHeaders(fromWebsite())->postJson('/api/v1/posting/drafts', ['category' => 'cars', 'ad_type' => 'sell'])->assertCreated()->json('data.id');
});

it('uploads a photo through a signed URL without cookies and keeps a clean copy without its GPS position (K-2-04)', function (): void {
    $upload = TestPhotos::jpegWithGps(1600, 1200);
    $start = addPhoto($this->draft, strlen($upload))->assertCreated()
        ->assertJsonPath('data.photo.status', 'waiting')
        ->assertJsonPath('data.upload.method', 'PUT')
        ->assertJsonPath('data.upload.headers', ['Content-Type' => 'image/jpeg']);
    expect($start->json('data.upload.url'))->toStartWith(rtrim((string) config('app.url'), '/').'/api/v1/media/uploads/');

    $id = (string) $start->json('data.photo.id');
    putFile((string) $start->json('data.upload.url'), $upload)->assertNoContent();
    confirmPhoto($this->draft, $id)->assertOk()
        ->assertJsonPath('data.status', 'ready')
        ->assertJsonPath('data.position', 0)
        ->assertJsonPath('data.width', 1600)
        ->assertJsonPath('data.height', 1200)
        ->assertJsonPath('data.rejection', null);

    $row = photoRow($id);
    $disk = Storage::disk('media');
    $master = (string) $disk->get((string) $row->storage_key);
    expect($row->phash)->toMatch('/^[0-9a-f]{16}$/')
        ->and($disk->exists("incoming/{$id}"))->toBeFalse()
        ->and($disk->exists((string) $row->thumb_key))->toBeTrue()
        ->and($disk->exists((string) $row->screen_key))->toBeTrue()
        ->and(getimagesizefromstring((string) $disk->get((string) $row->screen_key))[0] ?? null)->toBe(1280)
        ->and($disk->exists((string) $row->medium_key))->toBeTrue()
        ->and(getimagesizefromstring((string) $disk->get((string) $row->medium_key))[0] ?? null)->toBe(800)
        ->and($master)->not->toContain('Exif')
        ->and($master)->not->toContain(TestPhotos::latitudeBytes())
        ->and(array_diff(TestPhotos::webpChunks($master), ['VP8 ', 'VP8L', 'VP8X', 'ALPH']))->toBe([]);

    // With one photo, the draft continues at the details (step 3).
    test()->withHeaders(fromWebsite())->getJson("/api/v1/posting/drafts/{$this->draft}")->assertOk()
        ->assertJsonPath('data.step', 3)
        ->assertJsonPath('data.photo_rules', ['min' => 1, 'max' => 10])
        ->assertJsonPath('data.photos.0.id', $id);
});

it('advises the seller about a dark or blurred photo, and keeps the photo either way (K-7-05)', function (): void {
    $sharp = TestPhotos::noise(1200, 900, 11);
    $fine = uploadPhoto($this->draft, TestPhotos::jpeg($sharp));
    $dark = uploadPhoto($this->draft, TestPhotos::jpeg(TestPhotos::darkened($sharp)));
    $soft = uploadPhoto($this->draft, TestPhotos::jpeg(TestPhotos::blurred(TestPhotos::noise(640, 480, 12))));

    expect($fine['advice'])->toBe([])
        ->and($dark['status'])->toBe('ready')
        ->and($dark['advice'])->toBe(['This photo looks dark. If you can, take it again in daylight or with the lights on. You can also keep it.'])
        ->and($soft['status'])->toBe('ready')
        ->and($soft['advice'])->toBe(['This photo looks blurred. If you can, hold the phone still and take it again. You can also keep it.'])
        // The numbers are kept, not the verdict: the limits are configuration.
        ->and(array_keys((array) photoRow($fine['id'])->quality))->toBe(['brightness', 'light', 'contrast', 'sharpness']);

    // In the seller's language.
    $inSinhala = test()->withHeaders([...fromWebsite(), 'Accept-Language' => 'si'])->getJson("/api/v1/posting/drafts/{$this->draft}")->assertOk()->json('data.photos.1.advice.0');
    expect($inSinhala)->toContain('අඳුරු');

    // A stricter limit changes the advice without reading the photo again.
    config(['media.photos.advice.dark_below' => 0]);
    test()->withHeaders(fromWebsite())->getJson("/api/v1/posting/drafts/{$this->draft}")->assertOk()->assertJsonPath('data.photos.1.advice', []);
});

it('measures and advises nothing while the photo advice is switched off (K-7-05)', function (): void {
    config(['media.photos.advice.enabled' => false]);

    $dark = uploadPhoto($this->draft, TestPhotos::jpeg(TestPhotos::darkened(TestPhotos::noise(1200, 900, 11))));

    expect($dark['advice'])->toBe([])->and(photoRow($dark['id'])->quality)->toBeNull();
});

it('stamps the Marketeka mark on a new photo as it is processed, with nothing for the seller to do (D27)', function (): void {
    $photo = uploadPhoto($this->draft, TestPhotos::jpeg(TestPhotos::plain(1600, 1200)));
    $row = photoRow((string) $photo['id']);
    $disk = Storage::disk('media');

    foreach ([$row->storage_key, $row->screen_key, $row->medium_key] as $key) {
        expect(TestPhotos::markTrace((string) $disk->get((string) $key)))->toBeGreaterThan(15);
    }
    // The thumbnail in lists stays clean.
    expect(TestPhotos::markTrace((string) $disk->get((string) $row->thumb_key)))->toBeLessThan(2);
});

it('leaves photos processed before the mark exactly as they are (D27)', function (): void {
    config(['media.watermark.enabled' => false]);
    $photo = uploadPhoto($this->draft, TestPhotos::jpeg(TestPhotos::plain(1600, 1200)));
    $row = photoRow((string) $photo['id']);
    $disk = Storage::disk('media');
    $before = array_map(static fn (?string $key): string => (string) $disk->get((string) $key), [$row->storage_key, $row->screen_key, $row->thumb_key]);
    // As a photo processed before the medium size existed, then the mark is switched on.
    $disk->delete((string) $row->medium_key);
    $row->forceFill(['medium_key' => null])->save();
    config(['media.watermark.enabled' => true]);

    $this->artisan('listings:photo-sizes')->assertSuccessful();

    $row->refresh();
    // The files it had are untouched, and the size made for it carries no mark either.
    expect(array_map(static fn (?string $key): string => (string) $disk->get((string) $key), [$row->storage_key, $row->screen_key, $row->thumb_key]))->toBe($before)
        ->and(TestPhotos::markTrace((string) $disk->get((string) $row->medium_key)))->toBeLessThan(2);
});

it('makes the sizes older photos are missing from their masters, once', function (): void {
    $photo = uploadPhoto($this->draft, TestPhotos::jpeg(TestPhotos::image(1600, 1200)));
    $row = photoRow((string) $photo['id']);
    $disk = Storage::disk('media');
    // As a photo processed before the screen and medium sizes existed.
    $disk->delete([(string) $row->screen_key, (string) $row->medium_key]);
    $row->forceFill(['screen_key' => null, 'medium_key' => null])->save();

    $this->artisan('listings:photo-sizes')->expectsOutputToContain('Photo sizes made for 1 photos')->assertSuccessful();

    $row->refresh();
    expect(getimagesizefromstring((string) $disk->get((string) $row->screen_key))[0] ?? null)->toBe(1280)
        ->and(getimagesizefromstring((string) $disk->get((string) $row->medium_key))[0] ?? null)->toBe(800)
        ->and((string) $disk->get((string) $row->medium_key))->not->toContain('Exif');

    // Again: nothing is missing.
    $this->artisan('listings:photo-sizes')->expectsOutputToContain('Photo sizes made for 0 photos')->assertSuccessful();
});

it('serves a ready photo through its signed link only, with no session', function (): void {
    $photo = uploadPhoto($this->draft);

    $full = test()->get((string) $photo['url'])->assertOk()
        ->assertHeader('Content-Type', 'image/webp')
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('Cross-Origin-Resource-Policy', 'same-site');
    expect((string) $full->headers->get('Cache-Control'))->toContain('private')
        ->and($full->headers->getCookies())->toBe([]);
    test()->get((string) $photo['thumb_url'])->assertOk();

    test()->get(str_replace('signature=', 'signature=0', (string) $photo['url']))->assertForbidden();
    test()->get(str_replace('/full?', '/thumb?', (string) $photo['url']))->assertForbidden();
    $this->travel(61)->minutes();
    test()->get((string) $photo['url'])->assertForbidden();
});

it('refuses an upload of a type or size it does not take', function (): void {
    addPhoto($this->draft, 1000, 'image/gif')->assertUnprocessable()
        ->assertJsonPath('error.fields.content_type.0', 'Choose a photo: JPEG, PNG or WebP.');
    addPhoto($this->draft, 11 * 1024 * 1024)->assertUnprocessable()
        ->assertJsonPath('error.fields.bytes.0', 'This photo is larger than 10 MB. Choose a smaller one.');
});

it('takes only the declared file at an upload URL, once, before it expires', function (): void {
    $photo = TestPhotos::jpeg(TestPhotos::image(800, 600));
    $start = addPhoto($this->draft, strlen($photo))->assertCreated();
    $url = (string) $start->json('data.upload.url');

    putFile($url, 'not a photo at all')->assertUnprocessable()->assertJsonPath('error.code', 'photo_type');
    putFile($url, $photo.str_repeat('x', 10))->assertStatus(413)->assertJsonPath('error.code', 'photo_too_large');
    putFile(str_replace('signature=', 'signature=0', $url), $photo)->assertForbidden();

    putFile($url, $photo)->assertNoContent();
    confirmPhoto($this->draft, (string) $start->json('data.photo.id'))->assertOk();
    putFile($url, $photo)->assertStatus(409)->assertJsonPath('error.code', 'upload_closed');

    $late = addPhoto($this->draft, strlen($photo))->assertCreated();
    $this->travel(11)->minutes();
    putFile((string) $late->json('data.upload.url'), $photo)->assertForbidden();
});

it('confirms only an upload that arrived, and only once', function (): void {
    $photo = TestPhotos::jpeg(TestPhotos::image(800, 600));
    $start = addPhoto($this->draft, strlen($photo))->assertCreated();
    $id = (string) $start->json('data.photo.id');

    confirmPhoto($this->draft, $id)->assertStatus(409)->assertJsonPath('error.code', 'upload_missing');

    putFile((string) $start->json('data.upload.url'), $photo)->assertNoContent();
    confirmPhoto($this->draft, $id)->assertOk()->assertJsonPath('data.status', 'ready');
    confirmPhoto($this->draft, $id)->assertOk()->assertJsonPath('data.status', 'ready');
});

it('rejects a stored file that is not a usable photo, with the reason for the seller', function (): void {
    // On R2 the upload goes straight to the bucket, so only the worker sees the file.
    $start = addPhoto($this->draft, 2000)->assertCreated();
    $id = (string) $start->json('data.photo.id');
    Storage::disk('media')->put("incoming/{$id}", '<script>alert(1)</script>');

    confirmPhoto($this->draft, $id)->assertOk()
        ->assertJsonPath('data.status', 'rejected')
        ->assertJsonPath('data.url', null)
        ->assertJsonPath('data.rejection', 'This file is not a photo. Choose a JPEG, PNG or WebP photo.');
    expect(Storage::disk('media')->exists("incoming/{$id}"))->toBeFalse();

    $tiny = TestPhotos::jpeg(TestPhotos::image(200, 150));
    $small = addPhoto($this->draft, strlen($tiny))->assertCreated();
    putFile((string) $small->json('data.upload.url'), $tiny)->assertNoContent();
    test()->withHeaders(fromWebsite(['X-Locale' => 'si']))->postJson("/api/v1/posting/drafts/{$this->draft}/photos/{$small->json('data.photo.id')}/uploaded")->assertOk()
        ->assertJsonPath('data.rejection', 'භාණ්ඩය පෙන්වීමට මෙම ඡායාරූපය ඉතා කුඩායි. විශාල එකක් තෝරන්න.');
});

it('keeps at most the category maximum of photos, not counting uploads that never came', function (): void {
    foreach (range(1, 10) as $ignored) {
        addPhoto($this->draft, 5000)->assertCreated();
    }
    addPhoto($this->draft, 5000)->assertUnprocessable()
        ->assertJsonPath('error.code', 'photos_full')
        ->assertJsonPath('error.message', 'This ad has the most photos it can have (10). Remove one to add another.');

    $this->travel(11)->minutes();
    addPhoto($this->draft, 5000)->assertCreated();
});

it('puts the photos in the order given, the first as the cover', function (): void {
    $a = uploadPhoto($this->draft)['id'];
    $b = uploadPhoto($this->draft)['id'];
    $c = uploadPhoto($this->draft)['id'];

    test()->withHeaders(fromWebsite())->putJson("/api/v1/posting/drafts/{$this->draft}/photos/order", ['photos' => [$c, $a]])->assertOk()
        ->assertJsonPath('data.*.id', [$c, $a, $b])
        ->assertJsonPath('data.*.position', [0, 1, 2]);
    test()->withHeaders(fromWebsite())->getJson("/api/v1/posting/drafts/{$this->draft}/photos")->assertOk()
        ->assertJsonPath('data.*.id', [$c, $a, $b]);

    test()->withHeaders(fromWebsite())->putJson("/api/v1/posting/drafts/{$this->draft}/photos/order", ['photos' => [$c, '01JZZZZZZZZZZZZZZZZZZZZZZZ']])
        ->assertUnprocessable()->assertJsonPath('error.fields.photos.0', 'This photo is not one of the photos of this ad.');
});

it('removes a photo with its files, and discarding the draft removes them all', function (): void {
    $a = uploadPhoto($this->draft)['id'];
    $b = uploadPhoto($this->draft)['id'];
    [$aKey, $bKey] = [photoRow($a)->storage_key, photoRow($b)->storage_key];

    test()->withHeaders(fromWebsite())->deleteJson("/api/v1/posting/drafts/{$this->draft}/photos/{$a}")->assertNoContent();
    expect(Storage::disk('media')->exists((string) $aKey))->toBeFalse();
    test()->withHeaders(fromWebsite())->getJson("/api/v1/posting/drafts/{$this->draft}/photos")->assertOk()
        ->assertJsonPath('data.*.id', [$b])
        ->assertJsonPath('data.0.position', 0);

    test()->withHeaders(fromWebsite())->deleteJson("/api/v1/posting/drafts/{$this->draft}")->assertNoContent();
    expect(Storage::disk('media')->exists((string) $bKey))->toBeFalse()
        ->and(ListingMedia::query()->count())->toBe(0);
});

it('keeps photos to the member whose draft they are in', function (): void {
    $photo = uploadPhoto($this->draft)['id'];
    $this->travel(31)->seconds();
    signInMemberByCode('+94770000001')->assertOk();
    // A new request reads who is signed in again (the test keeps Sanctum's guard between requests).
    $this->app['auth']->forgetGuards();

    test()->withHeaders(fromWebsite())->getJson("/api/v1/posting/drafts/{$this->draft}/photos")->assertNotFound();
    addPhoto($this->draft, 5000)->assertNotFound();
    confirmPhoto($this->draft, $photo)->assertNotFound();
    test()->withHeaders(fromWebsite())->deleteJson("/api/v1/posting/drafts/{$this->draft}/photos/{$photo}")->assertNotFound();
    expect(photoRow($photo)->status)->toBe(PhotoStatus::Ready);
});

it('needs no photo for a wanted ad', function (): void {
    test()->withHeaders(fromWebsite())->postJson('/api/v1/posting/drafts', ['category' => 'cars', 'ad_type' => 'wanted'])->assertCreated()
        ->assertJsonPath('data.photo_rules', ['min' => 0, 'max' => 10])
        ->assertJsonPath('data.photos', []);
});

it('deletes abandoned uploads, rejected photos and photos of discarded drafts, with their files', function (): void {
    $kept = uploadPhoto($this->draft)['id'];
    $orphan = uploadPhoto($this->draft)['id'];
    $waiting = addPhoto($this->draft, 5000)->assertCreated()->json('data.photo.id');
    $orphanKey = (string) photoRow($orphan)->storage_key;
    // A pruned draft (MassPrunable deletes rows without events) leaves its photos without a draft.
    ListingMedia::query()->where('public_id', $orphan)->update(['draft_id' => null]);

    $this->travel(25)->hours();
    $this->artisan('model:prune', ['--model' => [ListingMedia::class]])->assertSuccessful();

    expect(ListingMedia::query()->pluck('public_id')->all())->toBe([$kept])
        ->and(Storage::disk('media')->exists($orphanKey))->toBeFalse()
        ->and(Storage::disk('media')->exists((string) photoRow($kept)->storage_key))->toBeTrue()
        ->and($waiting)->toBeString();
});

it('lists drafts with their photos', function (): void {
    uploadPhoto($this->draft);
    test()->withHeaders(fromWebsite())->getJson('/api/v1/posting/drafts')->assertOk()
        ->assertJsonPath('data.0.photos.0.status', 'ready');
    expect(ListingDraft::query()->count())->toBe(1);
});
