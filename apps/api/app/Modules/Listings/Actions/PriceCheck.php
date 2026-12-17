<?php

declare(strict_types=1);

namespace App\Modules\Listings\Actions;

use App\Modules\Catalogue\Contracts\AdType;
use App\Modules\Catalogue\Contracts\PostingRules;
use App\Shared\I18n\Locale;
use App\Shared\Money\Currency;
use App\Shared\Money\Money;
use App\Shared\Money\MoneyFormatter;
use App\Shared\Money\PriceParser;

/**
 * An ad's price as the seller typed it ("48.5 lakhs", "4,850,000"), checked by one rule wherever a
 * price is set: the posting wizard's details step (K-2-06) and a business team's price changes
 * (K-5-05).
 *
 *   - Required, unless the ad is a wanted ad or its category says a price is optional.
 *   - Read as people type it (PriceParser), or refused as unreadable.
 *   - Outside the category's usual range, it must be confirmed: it catches bait prices and missing
 *     zeros.
 *
 * `error` is the reason it was refused: price_required, price_unreadable or price_unusual (the
 * last one is lifted by confirming); `message` says it in the request's language.
 */
final readonly class PriceCheck
{
    private function __construct(
        public ?Money $price,
        public ?string $error = null,
        public ?string $message = null,
    ) {}

    public static function of(string $typed, bool $confirmed, ?PostingRules $rules, AdType $adType, Currency|string $currency, Locale $locale): self
    {
        $typed = trim($typed);
        if ($typed === '') {
            return ($rules->priceRequired ?? true) && $adType !== AdType::Wanted
                ? new self(null, 'price_required', __('listings::errors.price_required', [], $locale->value))
                : new self(null);
        }
        $price = PriceParser::parse($typed, $currency);
        if ($price === null) {
            return new self(null, 'price_unreadable', __('listings::errors.price_unreadable', [], $locale->value));
        }
        if (! $confirmed && $rules !== null && self::unusual($price, $rules->priceMinMinor, $rules->priceMaxMinor)) {
            return new self($price, 'price_unusual', __('listings::errors.price_unusual', [
                'min' => MoneyFormatter::format(Money::ofMinor((int) $rules->priceMinMinor, $price->currency), $locale),
                'max' => MoneyFormatter::format(Money::ofMinor((int) $rules->priceMaxMinor, $price->currency), $locale),
            ], $locale->value));
        }

        return new self($price);
    }

    public function passed(): bool
    {
        return $this->error === null;
    }

    private static function unusual(Money $price, ?int $min, ?int $max): bool
    {
        return ($min !== null && $price->amountMinor < $min) || ($max !== null && $price->amountMinor > $max);
    }
}
