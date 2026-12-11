<?php

declare(strict_types=1);

namespace App\Modules\BackOffice\Http\Controllers\Catalogue;

use App\Modules\BackOffice\Http\CurrentStaff;
use App\Modules\Catalogue\Contracts\CatalogueStatus;
use App\Modules\Catalogue\Contracts\LocationLevel;
use App\Modules\Catalogue\Contracts\PlaceEditor;
use App\Shared\Table\TableQuery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Places and their aliases (K-1-19, ADM-01; `locations.manage`). Towns are added from their
 * district's page, areas from their town's.
 */
final class PlacesController
{
    private const array FIELDS = ['name_en', 'name_si', 'name_ta', 'aliases', 'postcode', 'lat', 'lng'];

    public function __construct(private readonly PlaceEditor $places) {}

    public function index(Request $request): Response
    {
        $query = TableQuery::fromRequest($request, sortable: ['name', 'slug'], filterable: ['level', 'district', 'status'], defaultSort: 'name');

        return Inertia::render('places/Index', [
            'places' => $this->places->table($query)->map(static fn (array $place): array => [
                ...$place,
                'url' => route('backoffice.places.edit', $place['id'], false),
            ])->toArray(),
            'query' => $query->toArray(),
            'districts' => $this->places->districts(),
            'levels' => array_map(static fn (LocationLevel $l): string => $l->value, LocationLevel::cases()),
            'statuses' => CatalogueStatus::values(),
        ]);
    }

    public function edit(int $id): Response
    {
        $place = $this->places->find($id) ?? abort(404);

        return Inertia::render('places/Form', [
            'place' => $place,
            'statuses' => CatalogueStatus::values(),
            'urls' => [
                'submit' => route('backoffice.places.update', $id, false),
                'add_child' => $place['child_level'] === null ? null : route('backoffice.places.create', $id, false),
                'children' => $place['level'] === LocationLevel::District->value ? route('backoffice.places.index', ['filter' => ['district' => $place['slug']]], false) : null,
                'parent' => $place['parent'] === null ? null : route('backoffice.places.edit', $place['parent']['id'], false),
                'back' => route('backoffice.places.index', absolute: false),
            ],
        ]);
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $this->places->find($id) ?? abort(404);
        $this->places->update($id, $request->only([...self::FIELDS, 'status']), self::staffId($request));

        return redirect()->route('backoffice.places.edit', $id)->with('status', self::saved());
    }

    public function create(int $parentId): Response
    {
        $parent = $this->places->find($parentId) ?? abort(404);
        if ($parent['child_level'] === null) {
            abort(404);
        }

        return Inertia::render('places/Form', [
            'place' => null,
            'parent' => ['id' => $parent['id'], 'name' => $parent['name_en'], 'level' => $parent['level'], 'child_level' => $parent['child_level']],
            'statuses' => CatalogueStatus::values(),
            'urls' => [
                'submit' => route('backoffice.places.store', $parentId, false),
                'back' => route('backoffice.places.edit', $parentId, false),
            ],
        ]);
    }

    public function store(Request $request, int $parentId): RedirectResponse
    {
        $this->places->find($parentId) ?? abort(404);
        $id = $this->places->create($parentId, $request->only(['slug', ...self::FIELDS]), self::staffId($request));

        return redirect()->route('backoffice.places.edit', $id)->with('status', self::saved('created'));
    }

    private static function staffId(Request $request): int
    {
        return CurrentStaff::of($request)->id ?? abort(403);
    }

    /** @return array{tone: string, message: string} */
    private static function saved(string $what = 'saved'): array
    {
        return ['tone' => 'success', 'message' => __("backoffice::catalogue.{$what}")];
    }
}
