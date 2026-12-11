<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Modules\Catalogue\Contracts\Markets;
use App\Shared\Features\Features;
use App\Shared\I18n\Locale;
use App\Shared\Settings\Settings;
use Illuminate\Http\JsonResponse;

/**
 * Facts about the API that clients need before anything else.
 */
final class MetaController
{
    /**
     * API information.
     *
     * @unauthenticated
     */
    public function __invoke(Markets $markets, Features $features, Settings $settings): JsonResponse
    {
        $market = $markets->default();
        $locale = Locale::current();

        return response()->json([
            'data' => [
                'name' => 'Marketeka',
                'api_version' => 'v1',
                // Every interface language the API can answer in.
                'locales' => Locale::all(),
                // The language of this response, chosen from X-Locale or Accept-Language.
                'locale' => $locale,
                // Server clock in UTC (ISO 8601), for one-time-code countdowns.
                'server_time' => now('UTC')->toIso8601ZuluString(),
                // The country this site serves: prices are in its currency, times shown in its time zone.
                'market' => [
                    'code' => (string) $market->code,
                    'name' => (string) $market->name($locale),
                    'currency' => (string) $market->currency->code,
                    'timezone' => (string) $market->timezone,
                    // Language for visitors who state no preference.
                    'default_locale' => $market->defaultLocale,
                ],
                /** @var array<string, bool> Switches the website follows: a feature that is off is hidden or explained (K-1-23). */
                'features' => (object) $features->public(),
                // A notice to show at the top of every page, in this response's language, or null.
                'notice' => $settings->text('site_notice', $locale),
                /** @var string|null Where to write with questions the report buttons do not cover (K-4-21), or null. */
                'contact_email' => is_string($email = $settings->get('contact_email')) ? $email : null,
                // The oldest app build that still works (K-4-24): an app with a lower build number asks its user to update. 0: none.
                'min_app_build' => (int) $settings->get('min_app_build'),
            ],
        ]);
    }
}
