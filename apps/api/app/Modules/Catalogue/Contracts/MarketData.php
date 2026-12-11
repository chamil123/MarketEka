<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Contracts;

use App\Shared\I18n\Locale;
use App\Shared\Money\Currency;

/**
 * A market (country) as other modules see it.
 */
final readonly class MarketData
{
    /**
     * @param  array<string, string>  $names  locale code => name
     * @param  list<Locale>  $locales
     */
    public function __construct(
        public int $id,
        public string $code,
        public array $names,
        public Currency $currency,
        public string $timezone,
        public Locale $defaultLocale,
        public array $locales,
    ) {}

    public function name(Locale $locale): string
    {
        return $this->names[$locale->value] ?? $this->names[Locale::fallback()->value];
    }
}
