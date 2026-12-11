<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Actions\Import;

use App\Modules\Catalogue\Contracts\MarketData;
use App\Modules\Catalogue\Models\Location;
use App\Shared\I18n\Text;
use App\Shared\Support\Csv;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Loads data/locations/out/locations.csv (the audited seed, K-0-13) into `locations`.
 *
 * Idempotent: rows are matched on (market, slug); running it twice writes nothing. A place that is
 * no longer in the file is retired, never deleted (07 §1), so old ads keep their place.
 * Written level by level with batched upserts (about 2,000 rows in a few queries); only new or
 * changed rows are written.
 */
final class ImportLocations
{
    private const array LEVELS = ['province', 'district', 'city', 'area'];

    private const array COMPARED = ['parent_id', 'level', 'name_en', 'name_si', 'name_ta', 'aliases', 'lat', 'lng', 'postcode', 'status'];

    public function __invoke(string $csvPath, MarketData $market): ImportResult
    {
        $rows = Csv::read($csvPath);
        $result = new ImportResult('locations');

        DB::transaction(function () use ($rows, $market, $result): void {
            $before = [];
            foreach (Location::query()->where('market_id', $market->id)->get() as $existing) {
                $before[$existing->slug] = self::comparable($existing->only([...self::COMPARED, 'path', 'id']));
            }
            /** @var array<string, int> $ids */
            $ids = array_map(static fn (array $row): int => (int) $row['id'], $before);

            $bySlug = [];
            foreach ($rows as $row) {
                if (! in_array($row['level'], self::LEVELS, true)) {
                    throw new RuntimeException("location {$row['key']}: unknown level {$row['level']}");
                }
                $bySlug[$row['key']] = $row;
            }

            $wanted = [];
            foreach (self::LEVELS as $level) {
                $batch = [];
                foreach ($bySlug as $slug => $row) {
                    if ($row['level'] !== $level) {
                        continue;
                    }
                    if ($row['parent'] !== '' && ! isset($ids[$row['parent']])) {
                        throw new RuntimeException("location {$slug}: parent {$row['parent']} is missing or at a lower level");
                    }
                    /** @var list<string> $aliases */
                    $aliases = json_decode($row['aliases'] === '' ? '[]' : $row['aliases'], true, flags: JSON_THROW_ON_ERROR);

                    $values = [
                        'parent_id' => $row['parent'] === '' ? null : $ids[$row['parent']],
                        'level' => $level,
                        'name_en' => Text::normalize($row['name_en'], singleLine: true),
                        'name_si' => Text::normalize($row['name_si'], singleLine: true),
                        'name_ta' => Text::normalize($row['name_ta'], singleLine: true),
                        'aliases' => array_map(static fn (string $a): string => Text::normalize($a, singleLine: true), $aliases),
                        'lat' => $row['lat'] === '' ? null : $row['lat'],
                        'lng' => $row['lng'] === '' ? null : $row['lng'],
                        'postcode' => $row['postcode'] === '' ? null : $row['postcode'],
                        'status' => 'active',
                    ];
                    $wanted[$slug] = self::comparable($values);

                    if (! isset($before[$slug]) || array_diff_assoc(self::flat($wanted[$slug]), self::flat(array_intersect_key($before[$slug], $wanted[$slug]))) !== []) {
                        $batch[] = ['market_id' => $market->id, 'slug' => $slug, 'path' => $before[$slug]['path'] ?? '/', ...$values, 'aliases' => json_encode($values['aliases'], JSON_UNESCAPED_UNICODE)];
                    }
                }

                foreach (array_chunk($batch, 500) as $chunk) {
                    Location::query()->upsert($chunk, ['market_id', 'slug'], [...self::COMPARED]);
                }
                if ($batch !== []) {
                    $ids = Location::query()->where('market_id', $market->id)->pluck('id', 'slug')->map(static fn ($id): int => (int) $id)->all();
                }
            }

            // materialised paths (/province/district/town/), then the counts
            $parents = [];
            foreach ($wanted as $slug => $values) {
                $parents[$ids[$slug]] = $values['parent_id'];
            }
            $pathUpdates = [];
            foreach ($wanted as $slug => $values) {
                $path = self::path($ids[$slug], $parents);
                $wanted[$slug]['path'] = $path;
                if (($before[$slug]['path'] ?? null) !== $path) {
                    $pathUpdates[] = ['market_id' => $market->id, 'slug' => $slug, 'path' => $path] + self::row($values);
                }
            }
            foreach (array_chunk($pathUpdates, 500) as $chunk) {
                Location::query()->upsert($chunk, ['market_id', 'slug'], ['path']);
            }

            foreach ($wanted as $slug => $values) {
                $old = isset($before[$slug]) ? array_intersect_key($before[$slug], $values) : null;
                $result->count($old === null, $old !== null && array_diff_assoc(self::flat($values), self::flat($old)) !== []);
            }

            $gone = array_keys(array_diff_key($before, $wanted));
            $toRetire = array_values(array_filter($gone, static fn (string $slug): bool => $before[$slug]['status'] !== 'retired'));
            if ($toRetire !== []) {
                $result->retired = Location::query()->where('market_id', $market->id)->whereIn('slug', $toRetire)->update(['status' => 'retired']);
            }
        });

        return $result;
    }

    /**
     * @param  array<int, int|null>  $parents  id => parent id
     */
    private static function path(int $id, array $parents): string
    {
        $chain = [$id];
        while (($parent = $parents[end($chain)] ?? null) !== null) {
            $chain[] = $parent;
        }

        return '/'.implode('/', array_reverse($chain)).'/';
    }

    /**
     * Values in one comparable form, whatever the database driver returns.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private static function comparable(array $values): array
    {
        foreach (['lat', 'lng'] as $coordinate) {
            if (array_key_exists($coordinate, $values) && $values[$coordinate] !== null) {
                $values[$coordinate] = number_format((float) $values[$coordinate], 6, '.', '');
            }
        }
        if (array_key_exists('parent_id', $values) && $values['parent_id'] !== null) {
            $values['parent_id'] = (int) $values['parent_id'];
        }

        return $values;
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, string>
     */
    private static function flat(array $values): array
    {
        return array_map(static fn ($v): string => is_array($v) ? (string) json_encode($v, JSON_UNESCAPED_UNICODE) : (string) $v, $values);
    }

    /**
     * The columns an upsert needs to insert a row (only used when the row exists already).
     *
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private static function row(array $values): array
    {
        return ['aliases' => json_encode($values['aliases'], JSON_UNESCAPED_UNICODE)] + $values;
    }
}
