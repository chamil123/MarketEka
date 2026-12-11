<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Actions;

use App\Modules\Catalogue\Contracts\AttributeType;
use App\Modules\Catalogue\Contracts\CatalogueStatus;
use App\Modules\Catalogue\Contracts\Categories;
use App\Modules\Catalogue\Contracts\CategorySuggestion;
use App\Modules\Catalogue\Contracts\CategorySuggestions;
use App\Modules\Catalogue\Contracts\Markets;
use App\Modules\Catalogue\Models\AttributeOption;
use App\Modules\Catalogue\Models\Category;
use App\Modules\Catalogue\Models\CategoryAttribute;
use App\Shared\I18n\Text;
use Illuminate\Support\Collection;

/**
 * "What are you posting?" (09 §5.5): an index of the categories ads can be posted in, and of the
 * options that identify an item in them (brands and models: a field another field depends on,
 * and the field that depends on it). Built once per catalogue version and kept in the cache.
 *
 * Matching, per entry: the whole query equal to a name (best), a name starting with it, then
 * every word of the query found in the entry's names. Categories come before brands, brands
 * before models, at the same quality.
 *
 * @phpstan-type Entry array{terms: list<string>, haystack: string, rank: int, slug: string, path: list<array<string, string>>, presets: list<array{key: string, value: string, labels: array<string, string>}>}
 */
final class EloquentCategorySuggestions implements CategorySuggestions
{
    public const int MIN_LENGTH = 2;

    private const int RANK_CATEGORY = 0;

    private const int RANK_BRAND = 1;

    private const int RANK_MODEL = 2;

    public function __construct(
        private readonly Markets $markets,
        private readonly Categories $categories,
    ) {}

    public function suggest(string $query, int $limit = 8): array
    {
        $query = self::fold($query);
        if (Text::length($query) < self::MIN_LENGTH) {
            return [];
        }
        $words = array_values(array_filter(explode(' ', $query)));

        $scored = [];
        foreach ($this->index() as $position => $entry) {
            $quality = self::quality($entry, $query, $words);
            if ($quality !== null) {
                $scored[] = [$quality, $entry['rank'], $position, $entry];
            }
        }
        usort($scored, static fn (array $a, array $b): int => [$a[0], $a[1], $a[2]] <=> [$b[0], $b[1], $b[2]]);

        $suggestions = [];
        $seen = [];
        foreach ($scored as [, , , $entry]) {
            // A model is one kind of item: offered once, in the first category that has it (the
            // catalogue's order). A brand alone stays in each of its categories (Toyota cars, vans).
            $key = $entry['rank'] === self::RANK_MODEL ? json_encode($entry['presets']) : $entry['slug'].'|'.json_encode($entry['presets']);
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $suggestions[] = new CategorySuggestion($entry['slug'], $entry['path'], $entry['presets']);
            if (count($suggestions) >= $limit) {
                break;
            }
        }

        return $suggestions;
    }

    public function terms(): array
    {
        $words = [];
        foreach ($this->index() as $entry) {
            foreach ($entry['terms'] as $term) {
                foreach (explode(' ', $term) as $word) {
                    $words[$word] = true;
                }
            }
        }
        unset($words['']);

        return array_map(strval(...), array_keys($words));
    }

    /**
     * @param  Entry  $entry
     * @param  list<string>  $words
     */
    private static function quality(array $entry, string $query, array $words): ?int
    {
        foreach ($entry['terms'] as $term) {
            if ($term === $query) {
                return 0;
            }
        }
        foreach ($entry['terms'] as $term) {
            if (str_starts_with($term, $query)) {
                return 1;
            }
        }
        foreach ($words as $word) {
            if (! str_contains($entry['haystack'], $word)) {
                return null;
            }
        }

        return 2;
    }

    /** @return list<Entry> */
    private function index(): array
    {
        $market = $this->markets->default();

        return CatalogueCache::remember("suggestions:{$market->code}", fn (): array => $this->build($market->id));
    }

    /** @return list<Entry> */
    private function build(int $marketId): array
    {
        $entries = [];
        $categories = Category::query()->where('market_id', $marketId)->where('status', CatalogueStatus::Active->value)->orderBy('position')->get()
            ->filter(fn (Category $c): bool => $this->categories->postingById($c->id)?->acceptsAds() === true);

        // One query for every form, with each field's options loaded once (fields share attributes).
        $fields = CategoryAttribute::query()
            ->whereIn('category_id', $categories->modelKeys())->where('status', CatalogueStatus::Active->value)
            ->whereHas('attribute', static fn ($q) => $q->where('status', CatalogueStatus::Active->value)
                ->whereIn('type', [AttributeType::Select->value, AttributeType::DependentSelect->value]))
            ->with(['attribute.options' => static fn ($q) => $q->where('status', CatalogueStatus::Active->value)->with('parentOption')])
            ->get()
            ->groupBy('category_id');

        foreach ($categories as $category) {
            $rules = $this->categories->postingById($category->id);
            if ($rules === null) {
                continue;
            }
            $names = array_merge(...array_map('array_values', $rules->path));
            $entries[] = self::entry([$category->name_en, $category->name_si, $category->name_ta], $names, self::RANK_CATEGORY, $rules->slug, $rules->path, []);

            foreach (self::identifyingOptions($fields->get($category->id, collect())) as [$option, $parent, $presets]) {
                $terms = [$option->label_en, $option->label_si, $option->label_ta, ...$option->aliases];
                $context = $parent === null ? [] : [$parent->label_en, $parent->label_si, $parent->label_ta, ...$parent->aliases];
                $entries[] = self::entry($terms, [...$terms, ...$context], $parent === null ? self::RANK_BRAND : self::RANK_MODEL, $rules->slug, $rules->path, $presets);
            }
        }

        return $entries;
    }

    /**
     * Options of the fields that identify an item in one category's form, each with the values
     * it sets.
     *
     * @param  Collection<int, CategoryAttribute>  $fields
     * @return list<array{0: AttributeOption, 1: AttributeOption|null, 2: list<array{key: string, value: string, labels: array<string, string>}>}>
     */
    private static function identifyingOptions(Collection $fields): array
    {
        $byAttribute = $fields->keyBy('attribute_id');
        $parents = $fields->pluck('attribute.depends_on_attribute_id')->filter()->all();
        $found = [];

        foreach ($fields as $field) {
            $attribute = $field->attribute;
            $dependent = $attribute->depends_on_attribute_id !== null && $byAttribute->has($attribute->depends_on_attribute_id);
            if (! $dependent && ! in_array($attribute->id, $parents, true)) {
                continue;
            }
            $subset = $field->options_subset;
            $parentKey = $dependent ? $byAttribute[$attribute->depends_on_attribute_id]->attribute->key : null;

            foreach ($attribute->options as $option) {
                if ($subset !== null && ! in_array($option->value, $subset, true)) {
                    continue;
                }
                $parent = $dependent ? $option->parentOption : null;
                if ($dependent && $parent === null) {
                    continue;
                }
                $presets = [];
                if ($parent !== null && $parentKey !== null) {
                    $presets[] = ['key' => $parentKey, 'value' => $parent->value, 'labels' => self::labels($parent)];
                }
                $presets[] = ['key' => $attribute->key, 'value' => $option->value, 'labels' => self::labels($option)];
                $found[] = [$option, $parent, $presets];
            }
        }

        return $found;
    }

    /**
     * @param  list<string>  $terms
     * @param  list<string>  $context
     * @param  list<array<string, string>>  $path
     * @param  list<array{key: string, value: string, labels: array<string, string>}>  $presets
     * @return Entry
     */
    private static function entry(array $terms, array $context, int $rank, string $slug, array $path, array $presets): array
    {
        $terms = array_values(array_unique(array_filter(array_map(self::fold(...), $terms))));

        return [
            'terms' => $terms,
            'haystack' => ' '.implode(' ', array_unique(array_map(self::fold(...), $context))),
            'rank' => $rank,
            'slug' => $slug,
            'path' => $path,
            'presets' => $presets,
        ];
    }

    /** @return array<string, string> */
    private static function labels(AttributeOption $option): array
    {
        return ['en' => $option->label_en, 'si' => $option->label_si, 'ta' => $option->label_ta];
    }

    /** Lower case, one Unicode form, single spaces: how names and queries are compared. */
    private static function fold(string $text): string
    {
        return mb_strtolower(Text::normalize($text, singleLine: true));
    }
}
