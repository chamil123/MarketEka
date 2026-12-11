<?php

declare(strict_types=1);

use App\Shared\Media\ImageProcessor;
use App\Shared\Media\ImageRejected;
use App\Shared\Media\ImageRules;
use App\Shared\Media\ImageType;
use App\Shared\Media\PerceptualHash;
use Tests\Support\TestPhotos;

/**
 * The photo pipeline's processing (K-2-03), and K-2-04: a phone photo with a GPS position is
 * stored without it (12 §1.7, because the tool's default was not verified).
 */
// The defaults are config/media.php's starting values; unit tests run without the app.
$rules = fn (array $overrides = []): ImageRules => ImageRules::fromConfig($overrides);

/** @return array<string, mixed>|false */
function exifOf(string $bytes): array|false
{
    $stream = fopen('php://memory', 'r+b');
    fwrite($stream, $bytes);
    rewind($stream);
    $exif = @exif_read_data($stream, 'ANY_TAG', true);
    fclose($stream);

    return $exif;
}

it('stores a photo with a GPS position without any metadata (K-2-04)', function () use ($rules): void {
    $upload = TestPhotos::jpegWithGps();

    // The upload really carries the position, as a phone writes it.
    expect(exifOf($upload)['GPS']['GPSLatitude'] ?? null)->toBe(['6/1', '55/1', '3756/100'])
        ->and($upload)->toContain(TestPhotos::latitudeBytes());

    $clean = (new ImageProcessor)->process($upload, $rules());

    foreach ([$clean->master, $clean->thumbnail] as $file) {
        expect(ImageType::sniff($file))->toBe(ImageType::Webp)
            // Only image data: no EXIF, XMP or ICC chunk.
            ->and(array_diff(TestPhotos::webpChunks($file), ['VP8 ', 'VP8L', 'VP8X', 'ALPH']))->toBe([])
            ->and($file)->not->toContain('Exif')
            ->and($file)->not->toContain(TestPhotos::latitudeBytes())
            ->and(exifOf($file))->toBeFalse();
    }
});

it('turns a photo the right way up from the camera orientation', function () use ($rules): void {
    // Orientation 6: the camera was turned; the photo shows turned a quarter clockwise.
    $clean = (new ImageProcessor)->process(TestPhotos::jpegWithGps(800, 600, 6), $rules());
    $image = imagecreatefromstring($clean->master);

    expect([$clean->width, $clean->height])->toBe([600, 800])
        // The red left half is now at the top.
        ->and((imagecolorat($image, 300, 20) >> 16) & 0xFF)->toBeGreaterThan(150)
        ->and(imagecolorat($image, 300, 780) & 0xFF)->toBeGreaterThan(150);
});

it('reduces the master and makes a photo for screens, a medium one and a thumbnail', function () use ($rules): void {
    $clean = (new ImageProcessor)->process(TestPhotos::jpeg(TestPhotos::image(3000, 2000)), $rules());

    expect([$clean->width, $clean->height])->toBe([2048, 1365])
        // The ad page's size (K-3-19): a phone needs about 1,100 px, and the master is over its image budget.
        ->and([$clean->screenWidth, $clean->screenHeight])->toBe([1280, 853])
        ->and(getimagesizefromstring($clean->screen)[0] ?? null)->toBe(1280)
        ->and(strlen($clean->screen))->toBeLessThan(strlen($clean->master))
        // Most phones need about 720 px: the medium size, a third of the screen size's bytes or less.
        ->and([$clean->mediumWidth, $clean->mediumHeight])->toBe([800, 533])
        ->and(getimagesizefromstring($clean->medium)[0] ?? null)->toBe(800)
        ->and(strlen($clean->medium))->toBeLessThan(strlen($clean->screen))
        ->and([$clean->thumbWidth, $clean->thumbHeight])->toBe([480, 320])
        ->and($clean->phash)->toMatch('/^[0-9a-f]{16}$/');
});

it('keeps a small photo at its size and flattens transparency on white', function () use ($rules): void {
    $image = imagecreatetruecolor(400, 400);
    imagesavealpha($image, true);
    imagefill($image, 0, 0, (int) imagecolorallocatealpha($image, 0, 0, 0, 127));
    $clean = (new ImageProcessor)->process(TestPhotos::png($image), $rules());

    expect([$clean->width, $clean->height])->toBe([400, 400])
        ->and(imagecolorat(imagecreatefromstring($clean->master), 200, 200) & 0xFFFFFF)->toBeGreaterThan(0xF0F0F0);
});

it('rejects what is not a usable photo, with the reason', function (string $bytes, string $reason, array $overrides = []) use ($rules): void {
    expect(fn () => (new ImageProcessor)->process($bytes, $rules($overrides)))
        ->toThrow(fn (ImageRejected $rejected) => expect($rejected->reason)->toBe($reason));
})->with([
    'text named .jpg' => ['just some text', ImageRejected::NOT_AN_IMAGE],
    'a script' => ['<?php echo 1;', ImageRejected::NOT_AN_IMAGE],
    'a GIF' => ['GIF89a'.str_repeat("\0", 20), ImageRejected::NOT_AN_IMAGE],
    'JPEG start, then junk' => ["\xFF\xD8\xFF".str_repeat('x', 200), ImageRejected::UNREADABLE],
    'a decompression bomb' => [TestPhotos::hugePngHeader(), ImageRejected::TOO_LARGE],
    'over the byte limit' => [TestPhotos::jpeg(TestPhotos::image(800, 600)), ImageRejected::TOO_LARGE, ['max_bytes' => 1000]],
    'too small to show the item' => [TestPhotos::jpeg(TestPhotos::image(200, 150)), ImageRejected::TOO_SMALL],
]);

it('gives the same photo nearly the same hash, and another photo a distant one', function () use ($rules): void {
    $processor = new ImageProcessor;
    $photo = TestPhotos::noise(1200, 900, 7);
    $smaller = imagescale($photo, 600, 450);

    $a = $processor->process(TestPhotos::jpeg($photo), $rules())->phash;
    $b = $processor->process(TestPhotos::jpeg($smaller, 60), $rules())->phash;
    $other = $processor->process(TestPhotos::jpeg(TestPhotos::noise(1200, 900, 8)), $rules())->phash;

    expect(PerceptualHash::distance($a, $b))->toBeLessThanOrEqual(PerceptualHash::SAME_PHOTO)
        ->and(PerceptualHash::distance($a, $other))->toBeGreaterThan(PerceptualHash::SAME_PHOTO)
        ->and(PerceptualHash::distance($a, $a))->toBe(0)
        ->and(PerceptualHash::informative($a))->toBeTrue();
});

it('does not compare plain photos, which all hash alike', function () use ($rules): void {
    $white = imagecreatetruecolor(800, 600);
    imagefill($white, 0, 0, (int) imagecolorallocate($white, 250, 250, 250));

    expect(PerceptualHash::informative((new ImageProcessor)->process(TestPhotos::jpeg($white), $rules())->phash))->toBeFalse()
        ->and(PerceptualHash::informative('ffffffffffffffff'))->toBeFalse()
        ->and(PerceptualHash::informative('0f0f0f0f0f0f0f0f'))->toBeTrue();
});
