<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Actions\Editor;

use App\Modules\Catalogue\Contracts\RuleTextEditor;
use App\Modules\Catalogue\Models\RuleCode;
use App\Shared\I18n\Locale;
use App\Shared\I18n\Text;
use App\Shared\Table\TableQuery;
use App\Shared\Table\TableResult;

/**
 * @phpstan-import-type RuleTextData from RuleTextEditor
 */
final class EloquentRuleTextEditor implements RuleTextEditor
{
    public function __construct(private readonly CatalogueChanges $changes) {}

    public function table(TableQuery $query): TableResult
    {
        $rules = RuleCode::query();
        $query->applySearch($rules, ['code', 'title_en', 'title_si', 'title_ta']);

        if (is_string($group = $query->filter('group')) && preg_match('/^[A-Z]$/', $group) === 1) {
            $rules->where('group', $group);
        }
        if (in_array($status = $query->filter('status'), ['active', 'retired'], true)) {
            $rules->where('status', $status);
        }
        // In the published order, as the rules page lists them.
        $query->applySort($rules, ['code' => 'position', 'updated' => 'updated_at']);

        return $query->paginate($rules, self::data(...));
    }

    public function find(int $id): ?array
    {
        $rule = RuleCode::query()->find($id);

        return $rule === null ? null : self::data($rule);
    }

    public function update(int $id, array $input, int $staffId, string $reason): void
    {
        $rule = RuleCode::query()->findOrFail($id);
        $fixable = self::fixable($rule);

        $input['reason'] = Text::normalize($reason, singleLine: true);
        $rules = ['reason' => ['required', 'string', 'min:10', 'max:500']];
        foreach (Locale::codes() as $code) {
            foreach (['title' => [160, true], 'explanation' => [2000, true], 'fix_hint' => [1000, $fixable]] as $field => [$max, $wanted]) {
                $name = "{$field}_{$code}";
                if (! $wanted) {
                    // A rule that cannot be fixed has no fix hint: the field is not offered.
                    unset($input[$name]);

                    continue;
                }
                // One paragraph each: the rules page and the seller's notice show them as such.
                $input[$name] = Text::normalize(is_string($input[$name] ?? null) ? $input[$name] : '', singleLine: true);
                $rules[$name] = ['required', 'string', "max:{$max}"];
            }
        }

        $data = $this->changes->validate($input, $rules);
        $reason = (string) $data['reason'];
        unset($data['reason']);

        $rule->fill($data);
        $this->changes->save($rule, 'rule_code', $staffId, $reason);
    }

    /** A rule ads can be fixed for has a fix hint (data/policy: every rule but the account ones). */
    private static function fixable(RuleCode $rule): bool
    {
        return trim((string) $rule->fix_hint_en) !== '';
    }

    /** @return RuleTextData */
    private static function data(RuleCode $rule): array
    {
        $locale = Locale::current();
        $group = $rule->getAttribute("group_{$locale->value}");

        return [
            'id' => $rule->id,
            'code' => $rule->code,
            'group' => $rule->group,
            'group_name' => is_string($group) && $group !== '' ? $group : $rule->group_en,
            'decision' => $rule->decision,
            'severity' => $rule->severity,
            'fixable' => self::fixable($rule),
            'title_en' => $rule->title_en,
            'title_si' => $rule->title_si,
            'title_ta' => $rule->title_ta,
            'explanation_en' => $rule->explanation_en,
            'explanation_si' => $rule->explanation_si,
            'explanation_ta' => $rule->explanation_ta,
            'fix_hint_en' => $rule->fix_hint_en,
            'fix_hint_si' => $rule->fix_hint_si,
            'fix_hint_ta' => $rule->fix_hint_ta,
            'status' => $rule->status,
            'updated_at' => $rule->updated_at?->toIso8601ZuluString(),
        ];
    }
}
