<?php

declare(strict_types=1);

use App\Modules\Identity\Actions\DeviceLabel;

/** Device names for the member's device list (K-1-14): the same words in every language. */
it('names a browser and its system', function (?string $userAgent, string $label): void {
    expect(DeviceLabel::fromUserAgent($userAgent))->toBe($label);
})->with([
    ['Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Mobile Safari/537.36', 'Chrome · Android'],
    ['Mozilla/5.0 (iPhone; CPU iPhone OS 18_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.1 Mobile/15E148 Safari/604.1', 'Safari · iPhone'],
    ['Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36 Edg/131.0', 'Edge · Windows'],
    ['Mozilla/5.0 (Linux; Android 14; SM-A156E) AppleWebKit/537.36 (KHTML, like Gecko) SamsungBrowser/26.0 Chrome/122.0 Mobile Safari/537.36', 'Samsung Internet · Android'],
    ['Mozilla/5.0 (Macintosh; Intel Mac OS X 14.6; rv:132.0) Gecko/20100101 Firefox/132.0', 'Firefox · Mac'],
    ['curl/8.5.0', ''],
    [null, ''],
]);

it('tidies an app\'s own name', function (): void {
    expect(DeviceLabel::fromAppName("  Galaxy   A15\n"))->toBe('Galaxy A15')
        ->and(DeviceLabel::fromAppName(null))->toBe('')
        ->and(mb_strlen(DeviceLabel::fromAppName(str_repeat('x', 100))))->toBe(60);
});
