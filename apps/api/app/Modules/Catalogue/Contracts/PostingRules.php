<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Contracts;

use App\Shared\I18n\Locale;

/**
 * The rules an ad in a category follows (07 §6), for the Listings module: which ad types, how it
 * is reviewed, the verification it needs, its price range, how long it runs, its photos, and the
 * free-ad limit for private sellers (empty at launch: no limit, BR2).
 */
final readonly class PostingRules
{
    /**
     * @param  list<array<string, string>>  $path  names (locale code => name) from the top category down to this one
     * @param  list<AdType>  $adTypes
     */
    public function __construct(
        public int $categoryId,
        public string $key,
        public string $slug,
        public array $path,
        public int $topCategoryId,
        public bool $open,
        public bool $leaf,
        public array $adTypes,
        public ReviewMode $reviewMode,
        public VerificationLevel $verification,
        public bool $priceRequired,
        public ?int $priceMinMinor,
        public ?int $priceMaxMinor,
        public ?int $freeActiveAdsPrivate,
        public int $lifetimeDays,
        public int $photoMin,
        public int $photoMax,
        /** The category's icon on the website (a key of its icon set; top categories only), or null. */
        public ?string $icon = null,
    ) {}

    /**
     * "Vehicles", "Cars": the path in one language.
     *
     * @return list<string>
     */
    public function pathIn(Locale $locale): array
    {
        return array_map(static fn (array $names): string => $names[$locale->value] ?? $names[Locale::fallback()->value] ?? '', $this->path);
    }

    /** The category's own name in one language. */
    public function name(Locale $locale): string
    {
        $path = $this->pathIn($locale);

        return $path[count($path) - 1] ?? $this->key;
    }

    public function allows(AdType $type): bool
    {
        return in_array($type, $this->adTypes, true);
    }

    /** Ads can be posted here: an open category with no sub-categories, not blocked. */
    public function acceptsAds(): bool
    {
        return $this->open && $this->leaf && $this->reviewMode !== ReviewMode::Blocked;
    }
}
