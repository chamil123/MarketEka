<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Contracts;

use App\Shared\I18n\Locale;

/**
 * One answer to "What are you posting?" (09 §5.5): a category to post in, and the values a typed
 * word already gives ("axio": Vehicles › Cars, with brand Toyota and model Axio).
 */
final readonly class CategorySuggestion
{
    /**
     * @param  list<array<string, string>>  $path  names (locale code => name), top category first
     * @param  list<array{key: string, value: string, labels: array<string, string>}>  $presets  field values, a parent before its child
     */
    public function __construct(
        public string $slug,
        public array $path,
        public array $presets,
    ) {}

    /** @return list<string> */
    public function pathIn(Locale $locale): array
    {
        return array_map(static fn (array $names): string => $names[$locale->value] ?? $names[Locale::fallback()->value] ?? '', $this->path);
    }
}
