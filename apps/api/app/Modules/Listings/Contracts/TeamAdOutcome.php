<?php

declare(strict_types=1);

namespace App\Modules\Listings\Contracts;

/**
 * What became of one ad in a team's change of many (K-5-05). Done: its status and price now, and
 * whether anything changed (`changed` is false when the ad already had that price). Not done: the
 * reason as an error code (not_found, listing_move_not_allowed, price_not_changeable,
 * price_required, price_unreadable, price_unusual) and a sentence in the request's language.
 */
final readonly class TeamAdOutcome
{
    private function __construct(
        public string $publicId,
        public bool $done,
        public bool $changed,
        public ?ListingStatus $status,
        public ?int $priceMinor,
        public ?string $currency,
        public ?string $error,
        public ?string $message,
    ) {}

    public static function done(string $publicId, ListingStatus $status, ?int $priceMinor, string $currency, bool $changed = true): self
    {
        return new self($publicId, true, $changed, $status, $priceMinor, $currency, null, null);
    }

    public static function failed(string $publicId, string $error, string $message): self
    {
        return new self($publicId, false, false, null, null, null, $error, $message);
    }
}
