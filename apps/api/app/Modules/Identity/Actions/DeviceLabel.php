<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Shared\I18n\ContactDetails;

/**
 * A short, language-neutral name for a device, from its browser's user agent: "Chrome · Android",
 * "Safari · iPhone". Product names are the same in every language, so the list needs no
 * translation. Empty when nothing is recognised: the website then says "unknown device" in its own
 * language. It is a hint for the member, never used for security decisions.
 */
final class DeviceLabel
{
    /** Checked in order: Edge and Samsung Internet also say "Chrome", Chrome also says "Safari". */
    private const array BROWSERS = [
        'Edg/' => 'Edge',
        'SamsungBrowser' => 'Samsung Internet',
        'OPR/' => 'Opera',
        'Firefox/' => 'Firefox',
        'FxiOS' => 'Firefox',
        'CriOS' => 'Chrome',
        'Chrome/' => 'Chrome',
        'Safari/' => 'Safari',
    ];

    private const array SYSTEMS = [
        'Android' => 'Android',
        'iPhone' => 'iPhone',
        'iPad' => 'iPad',
        'Windows' => 'Windows',
        'Mac OS X' => 'Mac',
        'CrOS' => 'ChromeOS',
        'Linux' => 'Linux',
    ];

    public static function fromUserAgent(?string $userAgent): string
    {
        $userAgent ??= '';
        $browser = self::first(self::BROWSERS, $userAgent);
        $system = self::first(self::SYSTEMS, $userAgent);

        $parts = array_values(array_filter([$browser, $system]));

        return implode(' · ', $parts);
    }

    /**
     * An app's own name for itself ("Pixel 8"), tidied and cut to fit. The app sends it, so it is
     * the sender's text: one with a link, phone number or address is dropped (empty), as it would
     * reach the member in the new-sign-in alert by WhatsApp or SMS (BR11; security review, 9 Dec 2026).
     */
    public static function fromAppName(?string $name): string
    {
        $name = trim((string) preg_replace('/\s+/u', ' ', (string) $name));

        return ContactDetails::in($name) || preg_match('~[a-z0-9-]\.[a-z]{2,}\b~i', $name) === 1 ? '' : mb_substr($name, 0, 60);
    }

    /**
     * @param  array<string, string>  $patterns
     */
    private static function first(array $patterns, string $userAgent): ?string
    {
        foreach ($patterns as $needle => $name) {
            if (str_contains($userAgent, $needle)) {
                return $name;
            }
        }

        return null;
    }
}
