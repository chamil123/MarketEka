<?php

declare(strict_types=1);

namespace App\Modules\BackOffice\Http\Controllers\Content;

use App\Modules\BackOffice\Http\CurrentStaff;
use App\Modules\BackOffice\Http\LocalTimes;
use App\Modules\Catalogue\Contracts\CannedReplyEditor;
use App\Modules\Catalogue\Contracts\RuleCodeData;
use App\Modules\Catalogue\Contracts\RuleCodes;
use App\Modules\Catalogue\Contracts\RuleDecision;
use App\Shared\I18n\Locale;
use App\Shared\Table\TableQuery;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Canned replies (K-L-04; `content.manage`): moderators' ready notes to sellers, in the three
 * languages, each with the rule it is offered with. Every change is in the audit log.
 */
final class CannedRepliesController
{
    private const array FIELDS = ['rule_code', 'position', 'text_en', 'text_si', 'text_ta'];

    public function __construct(
        private readonly CannedReplyEditor $replies,
        private readonly RuleCodes $rules,
        private readonly LocalTimes $times,
    ) {}

    public function index(Request $request): Response
    {
        $query = TableQuery::fromRequest($request, sortable: ['position', 'updated'], filterable: ['rule', 'status'], defaultSort: 'position');
        $locale = Locale::current()->value;

        return Inertia::render('content/replies/Index', [
            'replies' => $this->replies->table($query)->map(fn (array $reply): array => [
                'id' => $reply['id'],
                'key' => $reply['key'],
                'rule_code' => $reply['rule_code'],
                'text' => $reply["text_{$locale}"],
                'status' => $reply['status'],
                'updated_at' => $this->local($reply['updated_at']),
                'url' => route('backoffice.canned_replies.edit', $reply['id'], false),
            ])->toArray(),
            'query' => $query->toArray(),
            'rules' => $this->ruleChoices(),
            'urls' => ['create' => route('backoffice.canned_replies.create', absolute: false)],
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('content/replies/Form', [
            'reply' => null,
            'rules' => $this->ruleChoices(),
            'urls' => ['submit' => route('backoffice.canned_replies.store', absolute: false), 'back' => route('backoffice.canned_replies.index', absolute: false)],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $id = $this->replies->create($request->only(['key', ...self::FIELDS]), self::staffId($request));

        return redirect()->route('backoffice.canned_replies.edit', $id)->with('status', ['tone' => 'success', 'message' => __('backoffice::content.saved')]);
    }

    public function edit(int $id): Response
    {
        $reply = $this->replies->find($id) ?? abort(404);

        return Inertia::render('content/replies/Form', [
            'reply' => [...$reply, 'updated_at' => $this->local($reply['updated_at'])],
            'rules' => $this->ruleChoices(),
            'urls' => ['submit' => route('backoffice.canned_replies.update', $id, false), 'back' => route('backoffice.canned_replies.index', absolute: false)],
        ]);
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $this->replies->find($id) ?? abort(404);
        $this->replies->update($id, $request->only([...self::FIELDS, 'status']), self::staffId($request));

        return redirect()->route('backoffice.canned_replies.edit', $id)->with('status', ['tone' => 'success', 'message' => __('backoffice::content.saved')]);
    }

    /**
     * The rules a reply can go with: those that return or remove an ad (an account action sends
     * no note to a seller), in published order, in the staff member's language.
     *
     * @return list<array{value: string, label: string}>
     */
    private function ruleChoices(): array
    {
        $locale = Locale::current();

        return array_values(array_map(
            static fn (RuleCodeData $rule): array => ['value' => $rule->code, 'label' => "{$rule->code} · {$rule->title($locale)}"],
            array_filter($this->rules->all(), static fn (RuleCodeData $rule): bool => $rule->decision !== RuleDecision::Account),
        ));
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
