<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Actions\Import;

use App\Modules\Catalogue\Models\RuleCode;
use RuntimeException;

/**
 * Loads the published posting rules from data/policy/out/policy.json (K-0-14, K-2-18). Idempotent:
 * a rule is matched by its code; one that left the pack is retired, never deleted, because old
 * decisions name it.
 */
final class ImportRuleCodes
{
    public function __invoke(string $policyJson): ImportResult
    {
        $policy = json_decode((string) file_get_contents($policyJson), true, flags: JSON_THROW_ON_ERROR);
        if (! is_array($policy) || ! isset($policy['rule_codes'], $policy['groups'])) {
            throw new RuntimeException("{$policyJson} has no rule_codes or groups");
        }

        $result = new ImportResult('rule_codes');
        /** @var array<string, RuleCode> $existing */
        $existing = RuleCode::query()->get()->keyBy('code')->all();
        $seen = [];

        foreach (array_values((array) $policy['rule_codes']) as $position => $row) {
            $code = (string) $row['code'];
            $group = (array) ($policy['groups'][$row['group']] ?? []);
            $fixable = trim((string) ($row['fix_hint_en'] ?? '')) !== '';
            $applies = trim((string) ($row['applies_to'] ?? 'all'));

            $rule = $existing[$code] ?? new RuleCode(['code' => $code]);
            $rule->fill([
                'group' => (string) $row['group'],
                'group_en' => (string) ($group['en'] ?? $row['group_en'] ?? ''),
                'group_si' => (string) ($group['si'] ?? ''),
                'group_ta' => (string) ($group['ta'] ?? ''),
                'decision' => (string) $row['decision'],
                'severity' => (string) $row['severity'],
                'title_en' => (string) $row['title_en'],
                'title_si' => (string) $row['title_si'],
                'title_ta' => (string) $row['title_ta'],
                'explanation_en' => (string) $row['explanation_en'],
                'explanation_si' => (string) $row['explanation_si'],
                'explanation_ta' => (string) $row['explanation_ta'],
                'fix_hint_en' => $fixable ? (string) $row['fix_hint_en'] : null,
                'fix_hint_si' => $fixable ? (string) $row['fix_hint_si'] : null,
                'fix_hint_ta' => $fixable ? (string) $row['fix_hint_ta'] : null,
                'applies_to' => $applies === '' || $applies === 'all' ? [] : array_map('trim', explode(',', $applies)),
                'detect' => (string) ($row['detect'] ?? 'manual'),
                'appealable' => (bool) ($row['appealable'] ?? true),
                'basis' => ($row['basis'] ?? '') === '' ? null : (string) $row['basis'],
                'position' => $position,
                'status' => 'active',
            ]);
            $wasCreated = ! $rule->exists;
            $wasChanged = $rule->isDirty();
            $rule->save();
            $result->count($wasCreated, $wasChanged);
            $seen[$code] = true;
        }

        foreach ($existing as $code => $rule) {
            if (! isset($seen[$code]) && $rule->status !== 'retired') {
                $rule->update(['status' => 'retired']);
                $result->retired++;
            }
        }

        return $result;
    }
}
