<?php

declare(strict_types=1);

use App\Shared\Media\ImageProcessor;
use App\Shared\Media\ImageQuality;
use App\Shared\Media\ImageRules;
use Tests\Support\TestPhotos;

/**
 * How dark and how blurred a photo looks (K-7-05): image statistics, no model. The limits are
 * config/media.php's starting values; unit tests run without the app.
 */
$limits = ['dark_below' => 50, 'dark_light_below' => 150, 'blurry_below' => 18, 'min_contrast' => 40];

it('finds nothing wrong with a sharp photo taken in good light', function () use ($limits): void {
    $quality = ImageQuality::of(TestPhotos::noise(1200, 900, 7));

    expect($quality->problems($limits))->toBe([])
        ->and($quality->sharpness)->toBeGreaterThan(40)
        ->and($quality->brightness)->toBeGreaterThan(80)
        ->and($quality->contrast)->toBeGreaterThan(150);
});

it('says a photo out of focus looks blurred, whatever its size', function () use ($limits): void {
    $sharp = TestPhotos::noise(640, 480, 7);
    $soft = TestPhotos::blurred($sharp);

    expect(ImageQuality::of($soft)->problems($limits))->toBe([ImageQuality::BLURRY])
        ->and(ImageQuality::of($soft)->sharpness)->toBeLessThan(10)
        ->and(ImageQuality::of($sharp)->problems($limits))->toBe([])
        // A slight softness is not called blurred: only what a buyer would see.
        ->and(ImageQuality::of(TestPhotos::blurred(TestPhotos::noise(2048, 1536, 7), 2))->problems($limits))->toBe([]);
});

it('says a photo with nothing bright in it looks dark, but not a lit item in a dark room', function () use ($limits): void {
    $dim = ImageQuality::of(TestPhotos::darkened(TestPhotos::noise(1200, 900, 7)));

    // A dark room with a lit item: mostly black, with a bright patch.
    $room = TestPhotos::plain(1200, 900, 10);
    imagefilledrectangle($room, 400, 300, 800, 600, (int) imagecolorallocate($room, 230, 230, 230));

    expect($dim->problems($limits))->toBe([ImageQuality::DARK])
        ->and($dim->brightness)->toBeLessThan(30)
        ->and(ImageQuality::of($room)->brightness)->toBeLessThan(50)
        ->and(ImageQuality::of($room)->problems($limits))->toBe([]);
});

it('does not judge the sharpness of a picture with nothing in it', function () use ($limits): void {
    $wall = ImageQuality::of(TestPhotos::plain(800, 600, 180));

    expect($wall->contrast)->toBe(0)->and($wall->sharpness)->toBe(0)->and($wall->problems($limits))->toBe([]);
});

it('keeps its numbers as stored, and reads nothing from a photo processed before', function (): void {
    $quality = new ImageQuality(brightness: 120, light: 230, contrast: 200, sharpness: 61);

    expect(ImageQuality::fromArray($quality->toArray()))->toEqual($quality)
        ->and(ImageQuality::fromArray(null))->toBeNull()
        ->and(ImageQuality::fromArray(['brightness' => 120]))->toBeNull();
});

it('is measured by the image processor only when the rules ask, before the mark is stamped', function (): void {
    $upload = TestPhotos::jpeg(TestPhotos::noise(1200, 900, 7));
    $rules = ImageRules::fromConfig([]);

    expect((new ImageProcessor)->process($upload, $rules)->quality)->toBeNull()
        ->and((new ImageProcessor)->process($upload, $rules->measuringQuality())->quality?->problems([]))->toBe([]);
});
