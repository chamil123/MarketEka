<?php

declare(strict_types=1);

namespace App\Modules\Listings\Actions;

use App\Modules\Listings\Contracts\AdBrowse;
use App\Modules\Listings\Contracts\AdBrowsePage;
use App\Modules\Listings\Contracts\BrowsableAds;
use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Listings\Models\Listing;
use App\Shared\I18n\Text;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use InvalidArgumentException;

/**
 * The browse in SQL (K-3-13), on MySQL and on SQLite (tests):
 *
 * - words: MySQL's full-text index on titles (ngram parser), every word required; elsewhere a
 *   LIKE per word. How well the ngram parser serves Sinhala and Tamil is not verified [NV];
 * - a field of the category's form is read from `attribute_values`: "=" and "in" ask whether the
 *   value is, or (multi-select) contains, one of the values; ">=" and "<=" compare the number, a
 *   measure by its value in the first unit (`base`);
 * - counts group the ads found by a column, or by a field's value (text or yes/no).
 *
 * No index serves the fields of the form [A]: with a category and a place chosen, the rows read
 * are few; across all ads a field condition reads them all. It is the fallback, not the path.
 */
final class EloquentBrowsableAds implements BrowsableAds
{
    /** The index's field names that are columns. */
    private const array COLUMNS = [
        'category_id' => 'category_id', 'province_id' => 'province_id', 'district_id' => 'district_id', 'city_id' => 'city_id',
        'ad_type' => 'ad_type', 'seller_kind' => 'seller_kind', 'price_minor' => 'price_minor', 'negotiable' => 'is_negotiable',
        'published_at' => 'published_at', 'listed_at' => 'published_at',
        'top_until' => 'top_until', 'urgent_until' => 'urgent_until', 'featured_until' => 'featured_until',
    ];

    /** When an ad counts as listed for "newest": published, or bumped since (K-6-06). */
    private const string LISTED_AT = 'CASE WHEN bumped_at IS NOT NULL AND (published_at IS NULL OR bumped_at > published_at) THEN bumped_at ELSE published_at END';

    public function browse(AdBrowse $query): AdBrowsePage
    {
        $ads = Listing::query()->where('market_id', $query->marketId)->where('status', ListingStatus::Live->value)->whereNull('held_at');
        $this->words($ads, $query->words);
        foreach ($query->conditions as [$field, $op, $value]) {
            $this->condition($ads, $field, $op, $value);
        }

        $total = (clone $ads)->count();
        $ids = [];
        if ($query->limit > 0 && $total > $query->offset) {
            $page = clone $ads;
            self::order($page, $query->sort);
            $ids = array_map(strval(...), $page->offset($query->offset)->limit($query->limit)->pluck('public_id')->all());
        }

        $counts = [];
        foreach ($query->countBy as $field) {
            $counts[$field] = $this->counts(clone $ads, $field);
        }

        return new AdBrowsePage(array_values($ids), $total, $counts);
    }

    /**
     * @param  Builder<Listing>  $ads
     */
    private function words(Builder $ads, string $text): void
    {
        $mysql = self::mysql($ads);
        // Letters, their marks and digits make words; the joiner stays inside Sinhala ones.
        $words = array_values(array_filter(
            preg_split('/[^\p{L}\p{M}\p{N}\x{200D}]+/u', Text::normalize($text, singleLine: true)) ?: [],
            // MySQL's ngram index holds pieces of two letters: a word of one cannot be required.
            static fn (string $word): bool => $word !== '' && (! $mysql || mb_strlen($word) > 1),
        ));
        if ($words === []) {
            return;
        }

        if ($mysql) {
            $ads->whereFullText('title', implode(' ', array_map(static fn (string $word): string => '+"'.$word.'"', $words)), ['mode' => 'boolean']);

            return;
        }
        foreach ($words as $word) {
            $ads->whereRaw("title LIKE ? ESCAPE '!'", ['%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $word).'%']);
        }
    }

    /**
     * @param  Builder<Listing>  $ads
     */
    private function condition(Builder $ads, string $field, string $op, mixed $value): void
    {
        if (str_starts_with($field, 'attr.')) {
            $this->attribute($ads, substr($field, 5), $op, $value);

            return;
        }
        $column = self::COLUMNS[$field] ?? throw new InvalidArgumentException("Ads cannot be browsed by {$field}");
        if (in_array($field, ['published_at', 'top_until', 'urgent_until', 'featured_until'], true) && is_numeric($value)) {
            $value = CarbonImmutable::createFromTimestamp((int) $value);
        }

        match ($op) {
            '=' => $ads->where($column, $value),
            'in' => $ads->whereIn($column, (array) $value),
            '>=', '<=' => $ads->where($column, $op, $value),
            default => throw new InvalidArgumentException("Unknown operator {$op}"),
        };
    }

    /**
     * @param  Builder<Listing>  $ads
     */
    private function attribute(Builder $ads, string $key, string $op, mixed $value): void
    {
        $path = self::path($key);
        $mysql = self::mysql($ads);

        if ($op === '>=' || $op === '<=') {
            $number = $mysql
                ? "CAST(COALESCE(JSON_EXTRACT(attribute_values, '{$path}.base'), JSON_EXTRACT(attribute_values, '{$path}')) AS DECIMAL(20,3))"
                : "COALESCE(json_extract(attribute_values, '{$path}.base'), json_extract(attribute_values, '{$path}'))";
            $ads->whereRaw("{$number} {$op} ?", [is_numeric($value) ? $value + 0 : 0]);

            return;
        }
        if ($op !== '=' && $op !== 'in') {
            throw new InvalidArgumentException("Unknown operator {$op}");
        }

        $values = $op === 'in' ? array_values((array) $value) : [$value];
        if ($values === []) {
            $ads->whereRaw('1 = 0');

            return;
        }
        $ads->where(static function (Builder $any) use ($values, $mysql, $path): void {
            foreach ($values as $one) {
                $mysql
                    // The value at the path is the one given, or an array holding it.
                    ? $any->orWhereRaw("JSON_CONTAINS(attribute_values, ?, '{$path}')", [json_encode($one, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)])
                    // json_each gives a single value as one row, an array as one row per item.
                    : $any->orWhereRaw("EXISTS (SELECT 1 FROM json_each(listings.attribute_values, '{$path}') WHERE json_each.value = ?)", [is_bool($one) ? (int) $one : $one]);
            }
        });
    }

    /**
     * Value => ads found with it, the most first. Arrays (multi-select fields) are not counted.
     *
     * @param  Builder<Listing>  $ads
     * @return array<string, int>
     */
    private function counts(Builder $ads, string $field): array
    {
        if (str_starts_with($field, 'attr.')) {
            $path = self::path(substr($field, 5));
            $value = self::mysql($ads)
                ? "CASE JSON_TYPE(JSON_EXTRACT(attribute_values, '{$path}')) WHEN 'STRING' THEN JSON_UNQUOTE(JSON_EXTRACT(attribute_values, '{$path}')) WHEN 'BOOLEAN' THEN JSON_UNQUOTE(JSON_EXTRACT(attribute_values, '{$path}')) ELSE NULL END"
                : "CASE json_type(attribute_values, '{$path}') WHEN 'text' THEN json_extract(attribute_values, '{$path}') WHEN 'true' THEN 'true' WHEN 'false' THEN 'false' ELSE NULL END";
        } else {
            $value = $ads->getQuery()->getGrammar()->wrap(self::COLUMNS[$field] ?? throw new InvalidArgumentException("Ads cannot be counted by {$field}"));
        }

        $counts = [];
        foreach ($ads->toBase()->selectRaw("{$value} as value, count(*) as total")->groupBy('value')->get() as $row) {
            $key = $row->value ?? null;
            if ($key !== null && $key !== '') {
                $counts[(string) $key] = (int) $row->total;
            }
        }
        arsort($counts);

        return $counts;
    }

    /**
     * @param  Builder<Listing>  $ads
     * @param  list<string>  $rules
     */
    private static function order(Builder $ads, array $rules): void
    {
        foreach ($rules as $rule) {
            [$field, $direction] = array_pad(explode(':', $rule), 2, 'asc');
            $column = self::COLUMNS[$field] ?? null;
            if ($column === null || ! in_array($field, ['price_minor', 'published_at', 'listed_at'], true)) {
                continue; // the engine's own rules (quality, freshness by day) have no column to follow
            }
            if ($field === 'price_minor') {
                $ads->orderByRaw('price_minor IS NULL'); // no price last, either way
            }
            if ($field === 'listed_at') {
                $ads->orderByRaw(self::LISTED_AT.($direction === 'desc' ? ' desc' : ' asc'));

                continue;
            }
            $ads->orderBy($column, $direction === 'desc' ? 'desc' : 'asc');
        }
        $ads->orderByRaw(self::LISTED_AT.' desc')->orderByDesc('id');
    }

    /** A JSON path to a field of the form; its key is checked, as it goes into SQL. */
    private static function path(string $key): string
    {
        if (preg_match('/^[a-z0-9_]+$/', $key) !== 1) {
            throw new InvalidArgumentException("Ads cannot be browsed by the field {$key}");
        }

        return '$."'.$key.'"';
    }

    /**
     * @param  Builder<Listing>  $ads
     */
    private static function mysql(Builder $ads): bool
    {
        return $ads->getModel()->getConnection()->getDriverName() === 'mysql';
    }
}
