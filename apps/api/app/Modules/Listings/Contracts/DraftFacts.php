<?php

declare(strict_types=1);

namespace App\Modules\Listings\Contracts;

use App\Modules\Catalogue\Contracts\AdType;

/**
 * What another module may know of a draft (D29): whose it is, its category and ad type, whether it
 * is a new ad, and the field values saved so far. No photos, title, description or contact.
 */
final readonly class DraftFacts
{
    /**
     * @param  array<string, mixed>  $values  the field values as last saved at step 3 (empty before)
     */
    public function __construct(
        public string $publicId,
        public int $userId,
        public int $categoryId,
        public AdType $adType,
        public bool $isNew,
        public array $values,
        public int $readyPhotos,
    ) {}
}
