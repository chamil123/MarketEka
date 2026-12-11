<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Actions\Editor;

use App\Modules\Catalogue\Contracts\CatalogueStatus;
use App\Modules\Catalogue\Contracts\LocationLevel;
use App\Modules\Catalogue\Contracts\Markets;
use App\Modules\Catalogue\Contracts\PlaceEditor;
use App\Modules\Catalogue\Models\Location;
use App\Shared\I18n\Text;
use App\Shared\Table\TableQuery;
use App\Shared\Table\TableResult;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * @phpstan-import-type PlaceRowData from PlaceEditor
 * @phpstan-import-type PlaceData from PlaceEditor
 */
final class EloquentPlaceEditor implements PlaceEditor
{
    /** The level a new place gets under a parent of each level. Areas hold nothing. */
    private const array CHILD_LEVEL = ['province' => 'district', 'district' => 'city', 'city' => 'area'];

    public function __construct(
        private readonly Markets $markets,
        private readonly CatalogueChanges $changes,
    ) {}

    public function table(TableQuery $query): TableResult
    {
        $places = $this->places()->with('parent')->withCount('children');
        $query->applySearch($places, ['name_en', 'name_si', 'name_ta', 'slug', 'aliases']);

        if (($level = LocationLevel::tryFrom((string) $query->filter('level'))) !== null) {
            $places->where('level', $level->value);
        }
        if (($status = CatalogueStatus::tryFrom((string) $query->filter('status'))) !== null) {
            $places->where('status', $status->value);
        }
        if (($district = $query->filter('district')) !== null) {
            $id = $this->places()->where('level', 'district')->where('slug', $district)->value('id');
            $places->where(fn (Builder $q) => $q->where('id', $id ?? 0)->orWhere('path', 'like', '%/'.((int) $id).'/%'));
        }

        $query->applySort($places, ['name' => 'name_en', 'slug' => 'slug']);

        return $query->paginate($places, static fn (Location $place): array => [
            'id' => $place->id,
            'slug' => $place->slug,
            'level' => $place->level,
            'name_en' => $place->name_en,
            'name_si' => $place->name_si,
            'name_ta' => $place->name_ta,
            'parent' => $place->parent?->name_en,
            'aliases' => $place->aliases,
            'postcode' => $place->postcode,
            'status' => $place->status,
            'children' => (int) $place->getAttribute('children_count'),
        ]);
    }

    public function districts(): array
    {
        return $this->places()->where('level', 'district')->orderBy('name_en')->get()
            ->map(static fn (Location $d): array => ['slug' => $d->slug, 'name' => $d->name_en])->values()->all();
    }

    public function find(int $id): ?array
    {
        $place = $this->places()->with('parent')->withCount('children')->find($id);
        if ($place === null) {
            return null;
        }

        return [
            'id' => $place->id,
            'slug' => $place->slug,
            'level' => $place->level,
            'parent' => $place->parent === null ? null : ['id' => $place->parent->id, 'name' => $place->parent->name_en],
            'name_en' => $place->name_en,
            'name_si' => $place->name_si,
            'name_ta' => $place->name_ta,
            'aliases' => $place->aliases,
            'postcode' => $place->postcode,
            'lat' => $place->lat,
            'lng' => $place->lng,
            'status' => $place->status,
            'child_level' => self::CHILD_LEVEL[$place->level] ?? null,
            'children' => (int) $place->getAttribute('children_count'),
            'live_listing_count' => $place->live_listing_count,
        ];
    }

    public function create(int $parentId, array $input, int $staffId): int
    {
        $parent = $this->places()->findOrFail($parentId);
        $level = self::CHILD_LEVEL[$parent->level] ?? throw ValidationException::withMessages(['parent' => __('catalogue::editor.no_children', ['level' => $parent->level])]);
        $market = $this->markets->default();

        $data = $this->changes->validate($input, [
            'slug' => ['required', 'string', 'max:96', 'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/', Rule::unique('locations', 'slug')->where('market_id', $market->id)],
            ...self::textRules(),
        ]);

        $place = new Location([
            'market_id' => $market->id,
            'parent_id' => $parent->id,
            'level' => $level,
            'slug' => $data['slug'],
            'status' => CatalogueStatus::Active->value,
            ...self::values($data),
        ]);
        $place->path = '/';
        $this->changes->save($place, 'place', $staffId);
        $place->path = $parent->path.$place->id.'/';
        $place->saveQuietly();

        return $place->id;
    }

    public function update(int $id, array $input, int $staffId): void
    {
        $place = $this->places()->findOrFail($id);

        $data = $this->changes->validate($input, [
            ...self::textRules(),
            'status' => ['required', Rule::enum(CatalogueStatus::class)],
        ]);

        if ($data['status'] === CatalogueStatus::Retired->value && $place->status !== CatalogueStatus::Retired->value
            && $place->children()->where('status', '!=', CatalogueStatus::Retired->value)->exists()) {
            throw ValidationException::withMessages(['status' => __('catalogue::editor.retire_children_first')]);
        }

        $place->fill([...self::values($data), 'status' => $data['status']]);
        $this->changes->save($place, 'place', $staffId);
    }

    /** @return Builder<Location> */
    private function places(): Builder
    {
        return Location::query()->where('market_id', $this->markets->default()->id);
    }

    /** @return array<string, mixed> */
    private static function textRules(): array
    {
        return [
            'name_en' => ['required', 'string', 'max:96'],
            'name_si' => ['required', 'string', 'max:96'],
            'name_ta' => ['required', 'string', 'max:96'],
            'aliases' => ['present', 'array', 'max:30'],
            'aliases.*' => ['string', 'max:96'],
            'postcode' => ['nullable', 'string', 'regex:/^\d{5}$/'],
            'lat' => ['nullable', 'numeric', 'between:-90,90'],
            'lng' => ['nullable', 'numeric', 'between:-180,180'],
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function values(array $data): array
    {
        $line = static fn (mixed $text): string => Text::normalize((string) $text, singleLine: true);
        /** @var list<string> $aliases */
        $aliases = $data['aliases'];

        return [
            'name_en' => $line($data['name_en']),
            'name_si' => $line($data['name_si']),
            'name_ta' => $line($data['name_ta']),
            'aliases' => array_values(array_unique(array_filter(array_map($line, $aliases), static fn (string $a): bool => $a !== ''))),
            'postcode' => $data['postcode'] ?? null,
            'lat' => isset($data['lat']) ? number_format((float) $data['lat'], 6, '.', '') : null,
            'lng' => isset($data['lng']) ? number_format((float) $data['lng'], 6, '.', '') : null,
        ];
    }
}
