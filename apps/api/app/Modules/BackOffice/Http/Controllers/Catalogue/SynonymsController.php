<?php

declare(strict_types=1);

namespace App\Modules\BackOffice\Http\Controllers\Catalogue;

use App\Modules\BackOffice\Http\CurrentStaff;
use App\Modules\Catalogue\Contracts\SynonymEditor;
use App\Modules\Catalogue\Contracts\SynonymScope;
use App\Shared\Table\TableQuery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The search synonym dictionary (K-3-04, ADM-10; `catalogue.manage`): groups of words buyers
 * may type for the same thing. Saving one tells search, which uses it within a minute.
 */
final class SynonymsController
{
    private const array FIELDS = ['term', 'equivalents', 'scope'];

    public function __construct(private readonly SynonymEditor $synonyms) {}

    public function index(Request $request): Response
    {
        $query = TableQuery::fromRequest($request, sortable: ['term', 'updated'], filterable: ['scope', 'status'], defaultSort: 'term');

        return Inertia::render('synonyms/Index', [
            'synonyms' => $this->synonyms->table($query)->map(static fn (array $group): array => [
                ...$group,
                'url' => route('backoffice.synonyms.edit', $group['id'], false),
            ])->toArray(),
            'query' => $query->toArray(),
            'scopes' => SynonymScope::values(),
            'urls' => ['create' => route('backoffice.synonyms.create', absolute: false)],
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('synonyms/Form', [
            'synonym' => null,
            'scopes' => SynonymScope::values(),
            'urls' => ['submit' => route('backoffice.synonyms.store', absolute: false), 'back' => route('backoffice.synonyms.index', absolute: false)],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $id = $this->synonyms->create($request->only(self::FIELDS), self::staffId($request));

        return redirect()->route('backoffice.synonyms.edit', $id)->with('status', self::saved('created'));
    }

    public function edit(int $id): Response
    {
        return Inertia::render('synonyms/Form', [
            'synonym' => $this->synonyms->find($id) ?? abort(404),
            'scopes' => SynonymScope::values(),
            'urls' => ['submit' => route('backoffice.synonyms.update', $id, false), 'back' => route('backoffice.synonyms.index', absolute: false)],
        ]);
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $this->synonyms->find($id) ?? abort(404);
        $this->synonyms->update($id, $request->only([...self::FIELDS, 'status']), self::staffId($request));

        return redirect()->route('backoffice.synonyms.edit', $id)->with('status', self::saved());
    }

    private static function staffId(Request $request): int
    {
        return CurrentStaff::of($request)->id ?? abort(403);
    }

    /** @return array{tone: string, message: string} */
    private static function saved(string $what = 'saved'): array
    {
        return ['tone' => 'success', 'message' => __("backoffice::catalogue.{$what}").' '.__('backoffice::catalogue.synonyms.applied')];
    }
}
