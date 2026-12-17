<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Photos (K-2-03; 10 §8, 12 §1.7)
|--------------------------------------------------------------------------
|
| Where ad photos are kept, and the limits of the pipeline: the phone reduces a photo to 2048 px
| before upload, the upload goes straight to storage through a short-lived signed URL, and a
| queued job checks it, re-encodes it without metadata and stores a clean master and thumbnail.
| The original is deleted. Starting values [A]: change them here, never in code.
*/

return [
    // The disk (config/filesystems.php): "media", files on this server, until hosting is chosen;
    // "r2", the private Cloudflare R2 bucket (K-1-03). The website does not change between them.
    'disk' => env('MEDIA_DISK', 'media'),

    // The queue connection that processes photos (null: QUEUE_CONNECTION). "sync" processes the
    // photo during the request that confirms the upload, for a server with no queue worker.
    'queue' => env('MEDIA_QUEUE'),

    'photos' => [
        // What may be uploaded, checked from the file's bytes by the worker.
        'types' => ['image/jpeg', 'image/png', 'image/webp'],
        // Bytes of an upload: phones send about 0.5 to 2 MB after reducing.
        'max_bytes' => 10 * 1024 * 1024,
        // Width × height, checked before decoding.
        'max_pixels' => 50_000_000,
        // The longer side of a photo must be at least this many pixels.
        'min_edge' => 320,
        // The clean master, the photo for screens, the medium one and the thumbnail (longer side,
        // WebP). The ad page offers medium, screen and thumbnail, and the phone picks the smallest
        // that is sharp enough: medium (about 60 KB) for most phones (412 px at 1.75×, 360 px at 2×
        // need about 720 px), screen (about 190 KB) for sharper ones that need about 1,100 px. The
        // master (about 550 KB) is over the page's image budget of 250 KB (12 §2.2, K-3-19). The
        // medium size was added on 10 Dec 2026: the lab's ad page waited on the 1280 px photo.
        'master_edge' => 2048,
        'screen_edge' => 1280,
        'medium_edge' => 800,
        'thumb_edge' => 480,
        'quality' => 82,
        // PHP memory for decoding one photo (GD needs about 4 bytes per pixel).
        'memory_limit' => '512M',
        // How long an upload URL works, and how long a photo's link works.
        'upload_minutes' => 10,
        'link_minutes' => 60,
        // Uploads never confirmed, rejected photos, and photos of discarded drafts are deleted after this.
        'abandoned_hours' => 24,
        // Advice to the seller about a photo that looks dark or blurred (K-7-05). Image statistics
        // only, no model (App\Shared\Media\ImageQuality): the worker measures each new photo and
        // keeps the numbers; these limits turn them into advice when the photo is shown, so they
        // can change without reading photos again. Nothing is ever refused for it.
        //   dark: the average brightness (0–255) is under `dark_below` and even the brightest
        //         parts are under `dark_light_below` (a lit item in a dark room is not dark);
        //   blurred: the sharpness (0–100) is under `blurry_below`, in a photo with at least
        //         `min_contrast` between its dark and bright parts (a plain wall is not judged).
        // Measured on 15 sample photographs [O]: sharp ones 34 to 87, visibly blurred ones 17 or
        // less. Starting values [A], to check against real ad photos in the closed beta.
        'advice' => [
            'enabled' => (bool) env('PHOTO_ADVICE', true),
            'dark_below' => 50,
            'dark_light_below' => 150,
            'blurry_below' => 18,
            'min_contrast' => 40,
        ],
    ],

    // The Marketeka mark on ad photos (owner's decision D27, 11 Dec 2026): the name, white with a
    // soft shadow, over the centre of the photo, stamped by the worker as it processes a new upload,
    // so the seller does nothing. Only new uploads: photos processed before the mark stay as they
    // are, and the sizes remade from an older master (listings:photo-sizes), shop logos and
    // verification papers are never stamped (ImageRules::withWatermark is asked for by ProcessPhoto
    // alone). The file: apps/web/scripts/make_watermark.py.
    'watermark' => [
        'enabled' => (bool) env('PHOTO_WATERMARK', true),
        'file' => resource_path('media/watermark.png'),
        // How strongly it shows, 1 to 100 [A]: readable, and the photo still clear under it.
        'opacity' => 40,
        // Its width as a share of the photo's width [A].
        'width' => 0.45,
        // The sizes it goes on. The thumbnail (480 px, in lists) stays clean: at that size the
        // word would only be noise [A]. Add "thumb" to mark it too.
        'variants' => ['full', 'screen', 'medium'],
    ],
    // A shop's logo (K-5-03): small, square or not, cleaned like a photo; 512 px and 128 px [A].
    'logos' => [
        'max_bytes' => 2 * 1024 * 1024,
        'max_pixels' => 25_000_000,
        'min_edge' => 96,
        'master_edge' => 512,
        'screen_edge' => 512,
        'medium_edge' => 256,
        'thumb_edge' => 128,
        'quality' => 85,
    ],
];
