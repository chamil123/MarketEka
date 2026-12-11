<?php

declare(strict_types=1);

namespace App\Modules\BackOffice\Http\Controllers\Content;

use App\Modules\BackOffice\Http\CurrentStaff;
use App\Modules\BackOffice\Http\LocalTimes;
use App\Modules\Catalogue\Contracts\RuleCodes;
use App\Modules\Catalogue\Contracts\RuleTextEditor;
use App\Shared\I18n\Locale;
use App\Shared\Table\TableQuery;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The wording of the posting rules (K-4-21, ADM-05; `content.manage`): title, why and how to fix,
 * in three languages, changed with a reason. What a rule does stays with the policy pack.
 */
final class RuleTextsController
{
    private const array FIELDS = [
        'title_en', 'title_si', 'title_ta',
        'explanation_en', 'explanation_si', 'explanation_ta',
        'fix_hint_en', 'fix_hint_si', 'fix_hint_ta',
    ];

    public function __construct(
        private readonly RuleTextEditor $rules,
        private readonly RuleCodes $codes,
        private readonly LocalTimes $times,
    ) {}

    public function index(Request $request): Response
    {
        $query = TableQuery::fromRequest($request, sortable: ['code', 'updated'], filterable: ['group', 'status'], defaultSort: 'code');
        $locale = Locale::current();

        // The kinds of rule, in published order, for the filter.
        $groups = [];
        foreach ($this->codes->all() as $code) {
            $groups[$code->group] ??= $code->groupName($locale);
        }

        return Inertia::render('content/rules/Index', [
            'rules' => $this->rules->table($query)->map(fn (array $rule): array => [
                'id' => $rule['id'],
                'code' => $rule['code'],
                'group' => $rule['group'],
                'group_name' => $rule['group_name'],
                'title' => $rule["title_{$locale->value}"],
                'decision' => $rule['decision'],
                'status' => $rule['status'],
                'updated_at' => $this->local($rule['updated_at']),
                'url' => route('backoffice.rule_texts.edit', $rule['id'], false),
            ])->toArray(),
            'query' => $query->toArray(),
            'groups' => array_map(static fn (string $key, string $name): array => ['value' => $key, 'label' => $name], array_keys($groups), $groups),
        ]);
    }

    public function edit(int $id): Response
    {
        $rule = $this->rules->find($id) ?? abort(404);

        return Inertia::render('content/rules/Form', [
            'rule' => [...$rule, 'updated_at' => $this->local($rule['updated_at'])],
            'urls' => [
                'submit' => route('backoffice.rule_texts.update', $id, false),
                'back' => route('backoffice.rule_texts.index', absolute: false),
                'view' => rtrim((string) config('messaging.website_url'), '/')."/en/rules#{$rule['code']}",
            ],
        ]);
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $this->rules->find($id) ?? abort(404);
        $this->rules->update($id, $request->only(self::FIELDS), self::staffId($request), (string) $request->input('reason', ''));

        return redirect()->route('backoffice.rule_texts.edit', $id)->with('status', ['tone' => 'success', 'message' => __('backoffice::content.saved')]);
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
