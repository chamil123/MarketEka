<?php

declare(strict_types=1);

namespace App\Modules\BackOffice\Http\Controllers\Content;

use App\Modules\BackOffice\Http\CurrentStaff;
use App\Modules\BackOffice\Http\LocalTimes;
use App\Modules\Catalogue\Contracts\PageEditor;
use App\Modules\Catalogue\Contracts\PageGroup;
use App\Shared\I18n\Locale;
use App\Shared\Table\TableQuery;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The help pages and the about page (K-4-21, ADM-05; `content.manage`): a title, a summary and a
 * body in each language. Staff add help pages, change any page, and retire help pages; nothing is
 * deleted, and every change is in the audit log.
 */
final class PagesController
{
    private const array FIELDS = [
        'position',
        'title_en', 'title_si', 'title_ta',
        'summary_en', 'summary_si', 'summary_ta',
        'body_en', 'body_si', 'body_ta',
    ];

    public function __construct(
        private readonly PageEditor $pages,
        private readonly LocalTimes $times,
    ) {}

    public function index(Request $request): Response
    {
        $query = TableQuery::fromRequest($request, sortable: ['position', 'updated'], filterable: ['group', 'status'], defaultSort: 'position');
        $locale = Locale::current()->value;

        return Inertia::render('content/pages/Index', [
            'pages' => $this->pages->table($query)->map(fn (array $page): array => [
                'id' => $page['id'],
                'key' => $page['key'],
                'group' => $page['group'],
                'title' => $page["title_{$locale}"],
                'position' => $page['position'],
                'status' => $page['status'],
                'updated_at' => $this->local($page['updated_at']),
                'url' => route('backoffice.pages.edit', $page['id'], false),
            ])->toArray(),
            'query' => $query->toArray(),
            'groups' => PageGroup::values(),
            'urls' => ['create' => route('backoffice.pages.create', absolute: false)],
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('content/pages/Form', [
            'page' => null,
            'urls' => ['submit' => route('backoffice.pages.store', absolute: false), 'back' => route('backoffice.pages.index', absolute: false), 'view' => null],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $id = $this->pages->create($request->only(['key', ...self::FIELDS]), self::staffId($request));

        return redirect()->route('backoffice.pages.edit', $id)->with('status', ['tone' => 'success', 'message' => __('backoffice::content.saved')]);
    }

    public function edit(int $id): Response
    {
        $page = $this->pages->find($id) ?? abort(404);

        return Inertia::render('content/pages/Form', [
            'page' => [...$page, 'title' => $page['title_'.Locale::current()->value], 'updated_at' => $this->local($page['updated_at'])],
            'urls' => [
                'submit' => route('backoffice.pages.update', $id, false),
                'back' => route('backoffice.pages.index', absolute: false),
                // Where the website shows it, in English (the staff member switches language there).
                'view' => $page['status'] === 'active' ? self::website($page['group'] === PageGroup::About->value ? '/en/about' : "/en/help/{$page['key']}") : null,
            ],
        ]);
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $this->pages->find($id) ?? abort(404);
        $this->pages->update($id, $request->only([...self::FIELDS, 'status']), self::staffId($request));

        return redirect()->route('backoffice.pages.edit', $id)->with('status', ['tone' => 'success', 'message' => __('backoffice::content.saved')]);
    }

    private static function website(string $path): string
    {
        return rtrim((string) config('messaging.website_url'), '/').$path;
    }

    private function local(?string $iso): ?string
    {
        return $iso === null ? null : $this->times->dateTime(CarbonImmutable::parse($iso));
    }

    private static function staffId(Request $request): int
    {
        return CurrentStaff::of($request)->id ?? abort(403);
    }
}
