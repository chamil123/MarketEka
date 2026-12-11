<?php

declare(strict_types=1);

namespace App\Modules\BackOffice\Http\Controllers\Content;

use App\Modules\BackOffice\Http\CurrentStaff;
use App\Modules\BackOffice\Http\LocalTimes;
use App\Modules\Catalogue\Contracts\SafetyNoticeEditor;
use App\Shared\I18n\Locale;
use App\Shared\Table\TableQuery;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The wording of the safety advice (K-4-21, ADM-05; `content.manage`): each topic's title, short
 * advice and checklist in three languages. Shown on ad pages, in chat and in the safety centre.
 */
final class SafetyNoticesController
{
    private const array FIELDS = [
        'title_en', 'title_si', 'title_ta',
        'short_en', 'short_si', 'short_ta',
        'checklist_en', 'checklist_si', 'checklist_ta',
    ];

    public function __construct(
        private readonly SafetyNoticeEditor $notices,
        private readonly LocalTimes $times,
    ) {}

    public function index(Request $request): Response
    {
        $query = TableQuery::fromRequest($request, sortable: ['key', 'updated'], defaultSort: 'key');
        $locale = Locale::current()->value;

        return Inertia::render('content/safety/Index', [
            'notices' => $this->notices->table($query)->map(fn (array $notice): array => [
                'id' => $notice['id'],
                'key' => $notice['key'],
                'title' => $notice["title_{$locale}"],
                'used_by' => trans_choice('backoffice::content.safety.categories', $notice['categories'], ['count' => $notice['categories']]),
                'status' => $notice['status'],
                'updated_at' => $this->local($notice['updated_at']),
                'url' => route('backoffice.safety_notices.edit', $notice['id'], false),
            ])->toArray(),
            'query' => $query->toArray(),
        ]);
    }

    public function edit(int $id): Response
    {
        $notice = $this->notices->find($id) ?? abort(404);

        return Inertia::render('content/safety/Form', [
            'notice' => [
                ...$notice,
                'used_by' => trans_choice('backoffice::content.safety.categories', $notice['categories'], ['count' => $notice['categories']]),
                'updated_at' => $this->local($notice['updated_at']),
            ],
            'urls' => [
                'submit' => route('backoffice.safety_notices.update', $id, false),
                'back' => route('backoffice.safety_notices.index', absolute: false),
                'view' => rtrim((string) config('messaging.website_url'), '/')."/en/safety/{$notice['key']}",
            ],
        ]);
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $this->notices->find($id) ?? abort(404);
        $this->notices->update($id, $request->only(self::FIELDS), self::staffId($request));

        return redirect()->route('backoffice.safety_notices.edit', $id)->with('status', ['tone' => 'success', 'message' => __('backoffice::content.saved')]);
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
