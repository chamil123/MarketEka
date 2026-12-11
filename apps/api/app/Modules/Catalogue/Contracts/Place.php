<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Contracts;

use App\Shared\I18n\Locale;

/**
 * A place of the tree (06 §3), as other modules see it: a member's district, an ad's town, with
 * the place above it (a town's district, a district's province) and its approximate point.
 */
final readonly class Place
{
    /**
     * @param  array<string, string>  $names  locale code => name
     * @param  list<string>  $aliases  other names people use (romanised spellings, old names)
     */
    public function __construct(
        public int $id,
        public string $slug,
        public LocationLevel $level,
        public array $names,
        public ?int $parentId = null,
        public ?float $lat = null,
        public ?float $lng = null,
        public array $aliases = [],
    ) {}

    public function name(Locale $locale): string
    {
        return $this->names[$locale->value] ?? $this->names[Locale::fallback()->value];
    }
}
