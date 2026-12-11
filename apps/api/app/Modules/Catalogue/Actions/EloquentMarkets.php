<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Actions;

use App\Modules\Catalogue\Contracts\MarketData;
use App\Modules\Catalogue\Contracts\Markets;
use App\Modules\Catalogue\Models\Market;
use App\Shared\I18n\Locale;
use App\Shared\Money\Currency;
use RuntimeException;

final class EloquentMarkets implements Markets
{
    /** @var array<string, MarketData|null> */
    private array $loaded = [];

    public function default(): MarketData
    {
        $code = (string) config('markets.default');

        return $this->find($code) ?? throw new RuntimeException("The default market '{$code}' is missing from the markets table.");
    }

    public function find(string $code): ?MarketData
    {
        $code = strtolower($code);

        if (! array_key_exists($code, $this->loaded)) {
            $market = Market::query()->where('code', $code)->where('status', 'active')->first();
            $this->loaded[$code] = $market === null ? null : self::toData($market);
        }

        return $this->loaded[$code];
    }

    private static function toData(Market $market): MarketData
    {
        return new MarketData(
            id: $market->id,
            code: $market->code,
            names: ['en' => $market->name_en, 'si' => $market->name_si, 'ta' => $market->name_ta],
            currency: Currency::of($market->currency),
            timezone: $market->timezone,
            defaultLocale: Locale::from($market->default_locale),
            locales: array_map(static fn (string $code): Locale => Locale::from($code), $market->locales),
        );
    }
}
